<?php

namespace App\Modules\Orders\Actions;

use App\Modules\Cart\Models\Cart;
use App\Modules\Catalog\Services\CatalogGateway;
use App\Modules\Content\Models\StoreSetting;
use App\Modules\Identity\Models\Customer;
use App\Modules\Identity\Models\CustomerAddress;
use App\Modules\Inventory\Services\InventoryGateway;
use App\Modules\Marketing\Services\MarketingGateway;
use App\Modules\Orders\Models\Order;
use App\Modules\Orders\Models\OrderLine;
use App\Modules\Orders\Models\Payment;
use App\Modules\Payments\Services\PaymobClient;
use App\Modules\Shipping\Models\Area;
use App\Modules\Shipping\Models\Governorate;
use App\Modules\Shipping\Services\ShippingGateway;
use App\Shared\Http\BusinessException;
use App\Shared\Idempotency\IdempotencyStore;
use Illuminate\Support\Facades\DB;

final class PlaceOrder
{
    public function __construct(
        private CatalogGateway $catalog,
        private InventoryGateway $inventory,
        private ShippingGateway $shipping,
        private MarketingGateway $marketing,
        private IdempotencyStore $idempotency,
        private PaymobClient $paymob,
    ) {}

    /**
     * @param  array<string, mixed>  $input
     * @return array{status: int, body: array<string, mixed>}
     */
    public function handle(array $input, ?Customer $customer, string $cartToken, string $idempotencyKey): array
    {
        $actorType = $customer ? 'customer' : 'guest';
        $actorKey = $customer ? (string) $customer->id : $cartToken;
        $hash = hash('sha256', json_encode($input));
        if ($replay = $this->idempotency->replay($actorType, $actorKey, $idempotencyKey, $hash)) {
            return $replay;
        }

        $method = $input['payment_method'] ?? null;
        if (! in_array($method, ['cod', 'paymob'], true)) {
            throw new BusinessException('validation_error', ['ar' => 'طريقة الدفع غير معروفة', 'en' => 'Unknown payment method'], 422, 'payment_method');
        }

        $settings = StoreSetting::current();
        if ($method === 'cod' && ! $settings->cod_enabled) {
            throw new BusinessException('validation_error', ['ar' => 'الدفع عند الاستلام متوقف', 'en' => 'Cash on delivery is disabled'], 422, 'payment_method');
        }
        if ($method === 'paymob' && ! $settings->paymob_enabled) {
            throw new BusinessException('validation_error', ['ar' => 'الدفع بالبطاقة متوقف', 'en' => 'Card payment is disabled'], 422, 'payment_method');
        }

        $order = DB::transaction(function () use ($input, $customer, $cartToken, $method, $settings) {
            $cart = Cart::query()->where('token', $cartToken)->lockForUpdate()->first();
            if ($cart === null) {
                throw new BusinessException('not_found', ['ar' => 'السلة غير موجودة', 'en' => 'Cart was not found'], 404);
            }
            $cart->load('items.variant.product');
            if ($cart->items->isEmpty()) {
                throw new BusinessException('validation_error', ['ar' => 'السلة فارغة', 'en' => 'Cart is empty'], 422);
            }

            $address = $this->address($input, $customer);
            if ($method === 'paymob' && empty($address['email'])) {
                throw new BusinessException('validation_error', ['ar' => 'البريد مطلوب للدفع بالبطاقة', 'en' => 'Email is required for card payment'], 422, 'customer.email');
            }

            $snapshots = [];
            foreach ($cart->items as $item) {
                if ($item->variant === null || ! $item->variant->is_active || $item->variant->product?->status !== 'active') {
                    throw new BusinessException('stock_unavailable', [
                        'ar' => 'الكمية غير متاحة',
                        'en' => 'Stock is unavailable',
                    ], 409);
                }
                $snapshots[] = $this->catalog->variantSnapshot($item->product_variant_id);
            }
            $orderCode = trim((string) ($input['coupon_code'] ?? ''));
            if ($cart->coupon_code && $orderCode !== '' && MarketingGateway::normalizeCode($cart->coupon_code) !== MarketingGateway::normalizeCode($orderCode)) {
                throw new BusinessException('coupon_limit', [
                    'ar' => 'لا يمكن تطبيق أكثر من كوبون',
                    'en' => 'Only one coupon can be applied',
                ], 422, 'coupon_code');
            }
            $this->marketing->bindCheckout($orderCode !== '' ? $orderCode : null, $customer?->id, $address['mobile'] ?? null, true);
            $priced = $this->marketing->priceLines(array_map(fn ($snap, $item) => [
                'price_piasters' => $snap->price_piasters,
                'qty' => $item->qty,
                'variant_id' => $item->product_variant_id,
                'product_id' => $snap->product->id,
                'category_id' => $snap->product->category_id,
                'brand_id' => $snap->product->brand_id,
            ], $snapshots, $cart->items->all()));
            $summary = $this->marketing->checkoutSummary();

            $merchandise = 0;
            foreach ($cart->items as $index => $item) {
                $merchandise += $priced[$index]['unit_sale'] * $item->qty;
            }
            $quote = $this->shipping->quote($address['governorate_id'], $address['area_id'], $merchandise);
            $shipping = $quote->fee_piasters;
            $couponDiscount = (int) $summary['coupon_discount'];
            if ($summary['free_shipping']) {
                $couponDiscount = $shipping;
                $shipping = 0;
            }
            $total = $merchandise - (int) $summary['coupon_discount'] + $shipping;
            StoreSetting::query()->whereKey(1)->lockForUpdate()->first();
            $number = $this->nextNumber();
            $governorate = Governorate::query()->findOrFail($address['governorate_id']);
            $area = $address['area_id'] ? Area::query()->find($address['area_id']) : null;

            $order = Order::query()->create([
                'number' => $number,
                'customer_id' => $customer?->id,
                'guest_name' => $customer ? null : $address['name'],
                'guest_mobile' => $customer ? null : $address['mobile'],
                'guest_email' => $customer ? null : $address['email'],
                'status' => $method === 'cod' ? 'confirmed' : 'pending_payment',
                'payment_status' => $method === 'cod' ? 'cod_pending' : 'pending',
                'payment_method' => $method,
                'governorate_id' => $address['governorate_id'],
                'area_id' => $address['area_id'],
                'address_line' => $address['line'],
                'building' => $address['building'],
                'floor' => $address['floor'],
                'apartment' => $address['apartment'],
                'address_snapshot' => [
                    'governorate' => ['ar' => $governorate->name_ar, 'en' => $governorate->name_en],
                    'area' => $area ? ['ar' => $area->name_ar, 'en' => $area->name_en] : null,
                    'name' => $address['name'],
                    'mobile' => $address['mobile'],
                ],
                'merchandise_subtotal_piasters' => $merchandise,
                'flash_discount_piasters' => (int) $summary['flash_discount'],
                'coupon_discount_piasters' => $couponDiscount,
                'coupon_id' => $summary['coupon_id'],
                'coupon_code' => $summary['coupon_code'],
                'shipping_fee_piasters' => $shipping,
                'total_piasters' => $total,
                'reservation_expires_at' => $method === 'paymob' ? now()->addMinutes($settings->reservation_minutes) : null,
                'confirmed_at' => $method === 'cod' ? now() : null,
            ]);

            foreach ($cart->items as $index => $item) {
                $snap = $snapshots[$index];
                $price = $priced[$index];
                $line = OrderLine::query()->create([
                    'order_id' => $order->id,
                    'product_variant_id' => $item->product_variant_id,
                    'sku' => $snap->variant->sku,
                    'product_name_ar' => $snap->product->name_ar,
                    'product_name_en' => $snap->product->name_en,
                    'variant_name_ar' => $snap->variant->name_ar,
                    'variant_name_en' => $snap->variant->name_en,
                    'qty' => $item->qty,
                    'unit_base_price_piasters' => $price['unit_base'],
                    'unit_sale_price_piasters' => $price['unit_sale'],
                    'flash_discount_piasters' => $price['flash_discount'],
                    'coupon_discount_piasters' => $price['coupon_discount'],
                    'line_total_piasters' => $price['unit_sale'] * $item->qty - $price['coupon_discount'],
                    'flash_sale_item_id' => $price['flash_sale_item_id'],
                ]);
                $this->inventory->reserve($line);
            }

            $this->marketing->forOrder($order);
            $this->marketing->reservePromotions();
            if ($method === 'cod') {
                $this->inventory->commit($order);
                $this->marketing->commitPromotions();
            }

            Payment::query()->create([
                'order_id' => $order->id,
                'provider' => $method === 'cod' ? 'cod' : 'paymob',
                'status' => $method === 'cod' ? 'cod_pending' : 'pending',
                'amount_piasters' => $total,
            ]);

            $cart->items()->delete();

            return $order;
        });

        $payment = null;
        if ($method === 'paymob') {
            try {
                $payment = ['iframe_url' => $this->paymob->iframeFor($order->fresh(['lines']))];
            } catch (\Throwable $exception) {
                DB::transaction(function () use ($order) {
                    $fresh = $order->fresh();
                    $this->inventory->release($fresh);
                    $this->marketing->forOrder($fresh);
                    $this->marketing->releasePromotions();
                    $order->update(['status' => 'payment_failed', 'payment_status' => 'failed']);
                    $order->payments()->update(['status' => 'failed']);
                });
                throw new BusinessException('validation_error', [
                    'ar' => 'تعذر بدء الدفع',
                    'en' => 'Payment could not be started',
                ], 422);
            }
        }

        $body = [
            'data' => [
                'number' => $order->number,
                'status' => $order->fresh()->status,
                'payment_status' => $order->fresh()->payment_status,
                'payment_method' => $order->payment_method,
                'total_piasters' => (int) $order->total_piasters,
                'payment' => $payment,
            ],
            'meta' => (object) [],
            'errors' => [],
        ];
        $this->idempotency->store($actorType, $actorKey, $idempotencyKey, $hash, 201, ['status' => 201, 'body' => $body]);

        return ['status' => 201, 'body' => $body];
    }

    /**
     * @param  array<string, mixed>  $input
     * @return array<string, mixed>
     */
    private function address(array $input, ?Customer $customer): array
    {
        if ($customer && ! empty($input['address_id'])) {
            $saved = CustomerAddress::query()->where('customer_id', $customer->id)->findOrFail($input['address_id']);

            return [
                'name' => $customer->name,
                'mobile' => $customer->mobile,
                'email' => $customer->email,
                'governorate_id' => $saved->governorate_id,
                'area_id' => $saved->area_id,
                'line' => $saved->line,
                'building' => $saved->building,
                'floor' => $saved->floor,
                'apartment' => $saved->apartment,
            ];
        }

        $block = $input['address'] ?? null;
        $who = $input['customer'] ?? [];
        if (! is_array($block)) {
            throw new BusinessException('validation_error', ['ar' => 'العنوان مطلوب', 'en' => 'Address is required'], 422, 'address');
        }
        $name = $customer?->name ?? ($who['name'] ?? null);
        $mobile = $customer?->mobile ?? ($who['mobile'] ?? null);
        $email = $customer?->email ?? ($who['email'] ?? null);
        if (! $name || ! $mobile) {
            throw new BusinessException('validation_error', ['ar' => 'الاسم والموبايل مطلوبان', 'en' => 'Name and mobile are required'], 422, 'customer');
        }
        if (! preg_match('/^01\d{9}$/', (string) $mobile)) {
            throw new BusinessException('validation_error', [
                'ar' => 'الموبايل يجب أن يكون 11 رقمًا ويبدأ بـ 01',
                'en' => 'Mobile must be 11 digits starting with 01',
            ], 422, 'customer.mobile');
        }
        if ($customer && ! empty($input['save_address'])) {
            if (! empty($block['is_default']) || CustomerAddress::query()->where('customer_id', $customer->id)->where('is_default', true)->doesntExist()) {
                CustomerAddress::query()->where('customer_id', $customer->id)->update(['is_default' => false]);
            }
            CustomerAddress::query()->create([
                'customer_id' => $customer->id,
                'governorate_id' => $block['governorate_id'],
                'area_id' => $block['area_id'] ?? null,
                'line' => $block['line'],
                'building' => $block['building'] ?? null,
                'floor' => $block['floor'] ?? null,
                'apartment' => $block['apartment'] ?? null,
                'is_default' => true,
            ]);
        }

        return [
            'name' => $name,
            'mobile' => $mobile,
            'email' => $email,
            'governorate_id' => (int) $block['governorate_id'],
            'area_id' => isset($block['area_id']) ? (int) $block['area_id'] : null,
            'line' => $block['line'],
            'building' => $block['building'] ?? null,
            'floor' => $block['floor'] ?? null,
            'apartment' => $block['apartment'] ?? null,
        ];
    }

    private function nextNumber(): string
    {
        $day = now(config('store.timezone'))->format('Ymd');
        $prefix = 'HT-'.$day.'-';
        $latest = Order::query()->where('number', 'like', $prefix.'%')->lockForUpdate()->orderByDesc('number')->value('number');
        $seq = $latest ? ((int) substr($latest, -6)) + 1 : 1;

        return $prefix.str_pad((string) $seq, 6, '0', STR_PAD_LEFT);
    }
}
