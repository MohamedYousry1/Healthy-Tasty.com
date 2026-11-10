<?php

namespace App\Modules\Cart\Services;

use App\Modules\Cart\Models\Cart;
use App\Modules\Cart\Models\CartItem;
use App\Modules\Catalog\Services\CatalogGateway;
use App\Modules\Identity\Models\Customer;
use App\Modules\Shipping\Services\ShippingGateway;
use App\Shared\Http\BusinessException;
use Illuminate\Support\Facades\DB;

final class CartService
{
    public function __construct(private CatalogGateway $catalog, private ShippingGateway $shipping) {}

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
        if ($item) {
            $item->update(['qty' => $item->qty + $qty]);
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
        $subtotal = 0;
        foreach ($cart->items as $item) {
            $snap = $this->catalog->variantSnapshot($item->product_variant_id);
            $subtotal += $snap->price_piasters * $item->qty;
        }

        return $this->shipping->quote($governorateId, $areaId, $subtotal);
    }

    public function present(Cart $cart): array
    {
        $items = [];
        $subtotal = 0;
        foreach ($cart->items as $item) {
            $snap = $this->catalog->variantSnapshot($item->product_variant_id);
            $line = $snap->price_piasters * $item->qty;
            $subtotal += $line;
            $items[] = [
                'id' => $item->id,
                'product_variant_id' => $item->product_variant_id,
                'qty' => (int) $item->qty,
                'unit_price_piasters' => $snap->price_piasters,
                'line_total_piasters' => $line,
                'name' => $snap->product->namePair(),
            ];
        }

        return [
            'token' => $cart->token,
            'expires_at' => $cart->expires_at->toIso8601String(),
            'items' => $items,
            'merchandise_subtotal_piasters' => $subtotal,
            'amount_remaining_for_free_shipping_piasters' => null,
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
}
