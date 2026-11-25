<?php

namespace App\Modules\Cart\Services;

use App\Modules\Cart\Models\Cart;
use App\Modules\Cart\Models\CartItem;
use App\Modules\Catalog\Services\CatalogGateway;
use App\Modules\Identity\Models\Customer;
use App\Modules\Marketing\Services\MarketingGateway;
use App\Modules\Shipping\Services\ShippingGateway;
use App\Shared\Http\BusinessException;
use Illuminate\Support\Facades\DB;

final class CartService
{
    public function __construct(
        private CatalogGateway $catalog,
        private ShippingGateway $shipping,
        private MarketingGateway $marketing,
    ) {}

    public function create(?Customer $customer): Cart
    {
        return Cart::query()->create([
            'token' => bin2hex(random_bytes(32)),
            'customer_id' => $customer?->id,
            'expires_at' => now()->addDays(30),
        ]);
    }

    public function find(string $token): Cart
    {
        $cart = Cart::query()->where('token', $token)->first();
        if ($cart === null || $cart->expires_at->isPast()) {
            throw new BusinessException('not_found', [
                'ar' => 'السلة غير موجودة',
                'en' => 'Cart was not found',
            ], 404);
        }

        return $cart->load('items.variant.product');
    }

    public function addItem(Cart $cart, int $variantId, int $qty): Cart
    {
        $this->catalog->variantSnapshot($variantId);
        $item = $cart->items()->where('product_variant_id', $variantId)->first();
        $next = ($item?->qty ?? 0) + $qty;
        $this->marketing->bindCheckout($cart->coupon_code, $cart->customer_id, null, false);
        $this->marketing->assertCanAdd($variantId, $next);
        if ($item) {
            $item->update(['qty' => $next]);
        } else {
            $cart->items()->create(['product_variant_id' => $variantId, 'qty' => $qty]);
        }
        $this->touch($cart);

        return $this->find($cart->token);
    }

    public function updateItem(Cart $cart, int $itemId, int $qty): Cart
    {
        $item = $cart->items()->findOrFail($itemId);
        $item->update(['qty' => $qty]);
        $this->touch($cart);

        return $this->find($cart->token);
    }

    public function deleteItem(Cart $cart, int $itemId): Cart
    {
        $cart->items()->whereKey($itemId)->delete();
        $this->touch($cart);

        return $this->find($cart->token);
    }

    public function quote(Cart $cart, int $governorateId, ?int $areaId): object
    {
        $priced = $this->price($cart);
        $subtotal = 0;
        foreach ($priced as $row) {
            $subtotal += $row['unit_sale'] * $row['qty'];
        }
        $quote = $this->shipping->quote($governorateId, $areaId, $subtotal);
        if ($this->marketing->checkoutSummary()['free_shipping']) {
            $quote->shipping_fee_piasters = 0;
            $quote->fee_piasters = 0;
            $quote->amount_remaining_for_free_shipping_piasters = 0;
            $quote->total_piasters = $subtotal;
        }

        return $quote;
    }

    public function applyCoupon(Cart $cart, string $code): Cart
    {
        $code = trim($code);
        if ($cart->coupon_code && MarketingGateway::normalizeCode($cart->coupon_code) !== MarketingGateway::normalizeCode($code)) {
            throw new BusinessException('coupon_limit', [
                'ar' => 'لا يمكن تطبيق أكثر من كوبون',
                'en' => 'Only one coupon can be applied',
            ], 422, 'code');
        }
        $previous = $cart->coupon_code;
        $cart->coupon_code = $code;
        try {
            $this->price($cart);
        } catch (BusinessException $exception) {
            $cart->coupon_code = $previous;
            throw $exception;
        }
        $cart->save();
        $this->touch($cart);

        return $this->find($cart->token);
    }

    public function removeCoupon(Cart $cart): Cart
    {
        $cart->update(['coupon_code' => null]);
        $this->touch($cart);

        return $this->find($cart->token);
    }

    public function present(Cart $cart): array
    {
        $priced = $this->price($cart);
        $items = [];
        $subtotal = 0;
        $flash = 0;
        $coupon = 0;
        foreach ($cart->items as $index => $item) {
            $row = $priced[$index];
            $line = $row['unit_sale'] * $item->qty;
            $subtotal += $line;
            $flash += $row['flash_discount'] * $item->qty;
            $coupon += $row['coupon_discount'];
            $items[] = [
                'id' => $item->id,
                'product_variant_id' => $item->product_variant_id,
                'qty' => (int) $item->qty,
                'unit_price_piasters' => $row['unit_sale'],
                'line_total_piasters' => $line - $row['coupon_discount'],
                'name' => $item->variant->product->namePair(),
            ];
        }
        $summary = $this->marketing->checkoutSummary();

        return [
            'token' => $cart->token,
            'expires_at' => $cart->expires_at->toIso8601String(),
            'items' => $items,
            'merchandise_subtotal_piasters' => $subtotal,
            'flash_discount_piasters' => $flash,
            'coupon_code' => $summary['coupon_code'],
            'coupon_discount_piasters' => $summary['coupon_discount'],
            'shipping_fee_piasters' => null,
            'eta_min_days' => null,
            'eta_max_days' => null,
            'amount_remaining_for_free_shipping_piasters' => null,
            'total_piasters' => null,
            'server_now' => now(config('store.timezone'))->toIso8601String(),
        ];
    }

    public function merge(Customer $customer, ?string $token): void
    {
        if ($token === null || $token === '') {
            return;
        }
        $guest = Cart::query()->where('token', $token)->first();
        if ($guest === null) {
            return;
        }
        DB::transaction(function () use ($customer, $guest) {
            $account = Cart::query()->where('customer_id', $customer->id)->whereKeyNot($guest->id)->lockForUpdate()->first();
            if ($account === null) {
                $guest->update(['customer_id' => $customer->id, 'expires_at' => now()->addDays(30)]);

                return;
            }
            if ($account->items()->doesntExist()) {
                $account->delete();
                $guest->update(['customer_id' => $customer->id, 'expires_at' => now()->addDays(30)]);

                return;
            }
            foreach ($guest->items()->get() as $item) {
                $existing = $account->items()->where('product_variant_id', $item->product_variant_id)->first();
                if ($existing) {
                    $existing->update(['qty' => $existing->qty + $item->qty]);
                } else {
                    $account->items()->create([
                        'product_variant_id' => $item->product_variant_id,
                        'qty' => $item->qty,
                    ]);
                }
            }
            $guest->delete();
        });
    }

    private function touch(Cart $cart): void
    {
        $cart->update(['expires_at' => now()->addDays(30)]);
    }

    /**
     * @return list<array{unit_base: int, unit_sale: int, flash_discount: int, coupon_discount: int, flash_sale_item_id: int|null, qty: int}>
     */
    private function price(Cart $cart): array
    {
        $cart->loadMissing('items.variant.product');
        $this->marketing->bindCheckout($cart->coupon_code, $cart->customer_id, null, false);
        $lines = [];
        foreach ($cart->items as $item) {
            $snap = $this->catalog->variantSnapshot($item->product_variant_id);
            $lines[] = [
                'price_piasters' => $snap->price_piasters,
                'qty' => (int) $item->qty,
                'variant_id' => $item->product_variant_id,
                'product_id' => $snap->product->id,
                'category_id' => $snap->product->category_id,
                'brand_id' => $snap->product->brand_id,
            ];
        }
        $priced = $this->marketing->priceLines($lines);
        foreach ($priced as $index => $row) {
            $priced[$index]['qty'] = (int) $cart->items[$index]->qty;
        }

        return $priced;
    }
}
