<?php

namespace App\Modules\Payments\Services;

use App\Modules\Content\Models\StoreSetting;
use App\Modules\Orders\Models\Order;
use App\Shared\Money\Piasters;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;

class PaymobClient
{
    public function iframeFor(Order $order): string
    {
        $order->loadMissing('lines');
        $base = rtrim((string) config('services.paymob.base_url'), '/');
        $token = Cache::remember('paymob:auth-token', 50 * 60, function () use ($base) {
            $response = Http::post($base.'/api/auth/tokens', [
                'api_key' => config('services.paymob.api_key'),
            ]);
            $response->throw();

            return (string) $response->json('token');
        });

        $orderResponse = Http::withToken($token)->post($base.'/api/ecommerce/orders', [
            'auth_token' => $token,
            'delivery_needed' => false,
            'amount_cents' => (int) $order->total_piasters,
            'currency' => 'EGP',
            'merchant_order_id' => $order->number,
            'items' => $order->lines->map(fn ($line) => [
                'name' => $line->product_name_en,
                'amount_cents' => (int) $line->unit_sale_price_piasters,
                'quantity' => (int) $line->qty,
            ])->all(),
        ]);
        $orderResponse->throw();
        $paymobOrderId = $orderResponse->json('id');
        $order->payments()->update(['paymob_order_id' => $paymobOrderId, 'integration_id' => config('services.paymob.integration_id')]);

        $snapshot = $order->address_snapshot;
        $minutes = StoreSetting::current()->reservation_minutes;
        $key = Http::post($base.'/api/acceptance/payment_keys', [
            'auth_token' => $token,
            'amount_cents' => (int) $order->total_piasters,
            'expiration' => $minutes * 60,
            'order_id' => $paymobOrderId,
            'billing_data' => [
                'first_name' => $snapshot['name'] ?? 'Customer',
                'last_name' => 'Customer',
                'email' => $order->guest_email ?: 'customer@healthy-testy.local',
                'phone_number' => Piasters::toPaymobMobile((string) ($snapshot['mobile'] ?? '01000000000')),
                'street' => $order->address_line,
                'building' => $order->building ?: 'NA',
                'floor' => $order->floor ?: 'NA',
                'apartment' => $order->apartment ?: 'NA',
                'city' => $snapshot['governorate']['ar'] ?? 'NA',
                'state' => $snapshot['governorate']['ar'] ?? 'NA',
                'country' => 'EG',
                'postal_code' => 'NA',
                'shipping_method' => 'NA',
            ],
            'currency' => 'EGP',
            'integration_id' => (int) config('services.paymob.integration_id'),
            'lock_order_when_paid' => true,
        ]);
        $key->throw();

        return $base.'/api/acceptance/iframes/'.config('services.paymob.iframe_id').'?payment_token='.$key->json('token');
    }

    public function refund(Order $order): bool
    {
        $payment = $order->payments()->whereNotNull('paymob_transaction_id')->first();
        if ($payment === null) {
            return false;
        }
        $base = rtrim((string) config('services.paymob.base_url'), '/');
        $token = Cache::get('paymob:auth-token');
        if (! is_string($token) || $token === '') {
            $auth = Http::post($base.'/api/auth/tokens', ['api_key' => config('services.paymob.api_key')]);
            $auth->throw();
            $token = (string) $auth->json('token');
        }
        $response = Http::post($base.'/api/acceptance/void_refund/refund', [
            'auth_token' => $token,
            'transaction_id' => $payment->paymob_transaction_id,
            'amount_cents' => (int) $order->total_piasters,
        ]);
        if ($response->failed()) {
            $payment->update(['status' => 'refund_pending', 'raw_callback' => $response->json() ?? ['body' => $response->body()]]);
            $order->update(['payment_status' => 'refund_pending']);

            return false;
        }
        $payment->update(['status' => 'refunded']);
        $order->update(['payment_status' => 'refunded']);

        return true;
    }
}
