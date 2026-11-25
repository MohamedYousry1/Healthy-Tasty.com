<?php

namespace App\Modules\Payments\Actions;

use App\Modules\Inventory\Services\InventoryGateway;
use App\Modules\Marketing\Services\MarketingGateway;
use App\Modules\Orders\Models\Payment;
use App\Modules\Payments\Services\PaymobHmac;
use App\Shared\Http\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

final class HandlePaymobWebhook
{
    public function __construct(
        private PaymobHmac $hmac,
        private InventoryGateway $inventory,
        private MarketingGateway $marketing,
    ) {}

    public function __invoke(Request $request): JsonResponse
    {
        $obj = $request->input('obj', []);
        $given = (string) ($request->query('hmac') ?: $request->input('hmac', ''));
        if (! is_array($obj) || ! $this->hmac->valid($obj, $given)) {
            return ApiResponse::error('unauthenticated', [
                'ar' => 'توقيع الويبهوك غير صحيح',
                'en' => 'Webhook signature is invalid',
            ], 401);
        }

        DB::transaction(function () use ($obj, $request) {
            $payment = Payment::query()->where('paymob_order_id', (string) ($obj['order']['id'] ?? ''))->lockForUpdate()->first();
            if ($payment === null) {
                return;
            }
            $order = $payment->order()->lockForUpdate()->first();
            if ($order->status === 'confirmed' || $order->payment_status === 'review' || $order->status !== 'pending_payment') {
                return;
            }

            $success = filter_var($obj['success'] ?? false, FILTER_VALIDATE_BOOLEAN);
            $pending = filter_var($obj['pending'] ?? false, FILTER_VALIDATE_BOOLEAN);
            $transactionId = (string) ($obj['id'] ?? '');
            $payment->update([
                'raw_callback' => $request->all(),
                'paymob_transaction_id' => $transactionId !== '' ? $transactionId : $payment->paymob_transaction_id,
            ]);
            if ($pending) {
                return;
            }

            $amount = (int) ($obj['amount_cents'] ?? 0);
            $currency = (string) ($obj['currency'] ?? '');
            if ($success && ($amount !== (int) $order->total_piasters || $currency !== 'EGP')) {
                $this->inventory->release($order);
                $this->marketing->forOrder($order);
                $this->marketing->releasePromotions();
                $order->update(['payment_status' => 'review']);
                $payment->update(['status' => 'review']);

                return;
            }
            if ($success) {
                $this->inventory->commit($order);
                $this->marketing->forOrder($order);
                $this->marketing->commitPromotions();
                $order->update(['status' => 'confirmed', 'payment_status' => 'paid', 'confirmed_at' => now()]);
                $payment->update(['status' => 'paid']);
                DB::table('order_status_histories')->insert([
                    'order_id' => $order->id,
                    'from_status' => 'pending_payment',
                    'to_status' => 'confirmed',
                    'created_at' => now(),
                ]);

                return;
            }
            $this->inventory->release($order);
            $this->marketing->forOrder($order);
            $this->marketing->releasePromotions();
            $order->update(['status' => 'payment_failed', 'payment_status' => 'failed']);
            $payment->update(['status' => 'failed']);
        });

        return ApiResponse::ok(['status' => 'ok']);
    }
}
