<?php

namespace App\Modules\Marketing\Services;

use App\Modules\Catalog\Models\Category;
use App\Modules\Marketing\Models\Banner;
use App\Modules\Marketing\Models\Coupon;
use App\Modules\Marketing\Models\CouponRedemption;
use App\Modules\Marketing\Models\FlashSale;
use App\Modules\Marketing\Models\FlashSaleItem;
use App\Modules\Orders\Models\Order;
use App\Modules\Orders\Models\OrderLine;
use App\Shared\Http\BusinessException;
use App\Shared\Locale\ArabicNormalizer;
use App\Shared\Locale\BilingualData;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

final class MarketingGateway
{
    private ?string $couponCode = null;

    private ?int $customerId = null;

    private ?string $guestMobile = null;

    private bool $purchase = false;

    private ?Order $boundOrder = null;

    /** @var array{flash_discount: int, coupon_discount: int, free_shipping: bool, coupon_id: int|null, coupon_code: string|null} */
    private array $summary = [
        'flash_discount' => 0,
        'coupon_discount' => 0,
        'free_shipping' => false,
        'coupon_id' => null,
        'coupon_code' => null,
    ];

    public static function normalizeCode(string $code): string
    {
        return ArabicNormalizer::normalize(str_replace(' ', '', $code));
    }

    public function bindCheckout(?string $couponCode, ?int $customerId, ?string $guestMobile, bool $purchase): void
    {
        $this->couponCode = $couponCode !== null && trim($couponCode) !== '' ? trim($couponCode) : null;
        $this->customerId = $customerId;
        $this->guestMobile = $guestMobile;
        $this->purchase = $purchase;
    }

    public function forOrder(Order $order): void
    {
        $this->boundOrder = $order;
    }

    /**
     * @return array{flash_discount: int, coupon_discount: int, free_shipping: bool, coupon_id: int|null, coupon_code: string|null}
     */
    public function checkoutSummary(): array
    {
        return $this->summary;
    }

    /**
     * Phase 1 returns the base price and no discount. Phase 2 fills this class without changing the signature.
     *
     * @param  list<array{price_piasters: int, qty: int, variant_id?: int, product_id?: int, category_id?: int|null, brand_id?: int|null}>  $lines
     * @return list<array{unit_base: int, unit_sale: int, flash_discount: int, coupon_discount: int, flash_sale_item_id: int|null}>
     */
    public function priceLines(array $lines): array
    {
        $deals = $this->dealsFor(array_values(array_filter(array_map(
            fn (array $line) => isset($line['variant_id']) ? (int) $line['variant_id'] : null,
            $lines,
        ))));

        $priced = [];
        $flashTotal = 0;
        foreach ($lines as $line) {
            $base = (int) $line['price_piasters'];
            $qty = (int) $line['qty'];
            $deal = isset($line['variant_id']) ? ($deals[(int) $line['variant_id']] ?? null) : null;
            $sale = $base;
            $itemId = null;
            if ($deal instanceof FlashSaleItem) {
                $covers = $deal->remaining() >= $qty;
                if ($this->purchase && $deal->sold_out_behavior === 'show_sold_out' && ! $covers) {
                    throw $this->flashLimit();
                }
                if ($covers || ($deal->sold_out_behavior === 'show_sold_out' && ! $this->purchase)) {
                    $sale = $this->salePrice($base, $deal);
                    $itemId = $deal->id;
                }
            }
            $flashEach = max(0, $base - $sale);
            $flashTotal += $flashEach * $qty;
            $priced[] = [
                'unit_base' => $base,
                'unit_sale' => $sale,
                'flash_discount' => $flashEach,
                'coupon_discount' => 0,
                'flash_sale_item_id' => $itemId,
                'qty' => $qty,
                'product_id' => isset($line['product_id']) ? (int) $line['product_id'] : null,
                'category_id' => isset($line['category_id']) ? (int) $line['category_id'] : null,
                'brand_id' => isset($line['brand_id']) ? (int) $line['brand_id'] : null,
                'deal' => $deal,
            ];
        }

        $coupon = $this->resolveCoupon($priced);
        $discount = 0;
        $freeShipping = false;
        if ($coupon instanceof Coupon) {
            $bases = [];
            foreach ($priced as $row) {
                $bases[] = $this->eligible($coupon, $row) ? $row['unit_sale'] * $row['qty'] : 0;
            }
            $eligible = array_sum($bases);
            $merchandise = 0;
            foreach ($priced as $row) {
                $merchandise += $row['unit_sale'] * $row['qty'];
            }
            if ($merchandise < (int) $coupon->min_subtotal_piasters) {
                throw new BusinessException('coupon_minimum', [
                    'ar' => 'الطلب أقل من الحد الأدنى للكوبون',
                    'en' => 'The order is below the coupon minimum',
                ], 422, 'coupon_code');
            }
            if ($coupon->type === 'free_shipping') {
                $freeShipping = true;
            } else {
                if ($eligible <= 0) {
                    throw new BusinessException('coupon_invalid', [
                        'ar' => 'الكوبون لا يغطي منتجات السلة',
                        'en' => 'The coupon does not apply to this cart',
                    ], 422, 'coupon_code');
                }
                $discount = $coupon->type === 'percent'
                    ? intdiv($eligible * (int) $coupon->percent_bp, 10000)
                    : min((int) $coupon->value_piasters, $eligible);
                if ($coupon->max_discount_piasters !== null) {
                    $discount = min($discount, (int) $coupon->max_discount_piasters);
                }
                foreach ($this->distribute($discount, $bases) as $index => $share) {
                    $priced[$index]['coupon_discount'] = $share;
                }
            }
        }

        $this->summary = [
            'flash_discount' => $flashTotal,
            'coupon_discount' => $discount,
            'free_shipping' => $freeShipping,
            'coupon_id' => $coupon?->id,
            'coupon_code' => $coupon?->code,
        ];

        return array_map(fn (array $row) => [
            'unit_base' => $row['unit_base'],
            'unit_sale' => $row['unit_sale'],
            'flash_discount' => $row['flash_discount'],
            'coupon_discount' => $row['coupon_discount'],
            'flash_sale_item_id' => $row['flash_sale_item_id'],
        ], $priced);
    }

    public function reservePromotions(): void
    {
        $order = $this->boundOrder;
        if ($order === null) {
            return;
        }
        $order->load('lines');
        foreach ($order->lines as $line) {
            if ($line->flash_sale_item_id === null) {
                continue;
            }
            $item = FlashSaleItem::query()->whereKey($line->flash_sale_item_id)->lockForUpdate()->first();
            if ($item === null) {
                throw $this->flashLimit();
            }
            $this->guardCustomerCap($item, $line, $order);
            $updated = FlashSaleItem::query()
                ->whereKey($item->id)
                ->whereRaw('qty_allocated - qty_sold - qty_reserved >= ?', [(int) $line->qty])
                ->update(['qty_reserved' => DB::raw('qty_reserved + '.(int) $line->qty)]);
            if ($updated === 0) {
                throw $this->flashLimit();
            }
        }

        if ($this->summary['coupon_id'] === null) {
            return;
        }
        $coupon = Coupon::query()->whereKey($this->summary['coupon_id'])->lockForUpdate()->first();
        if ($coupon === null || ! $this->withinLimits($coupon)) {
            throw new BusinessException('coupon_invalid', [
                'ar' => 'الكوبون غير صالح',
                'en' => 'The coupon is not valid',
            ], 422, 'coupon_code');
        }
        CouponRedemption::query()->create([
            'coupon_id' => $coupon->id,
            'order_id' => $order->id,
            'customer_id' => $order->customer_id,
            'guest_mobile' => $this->guestMobile,
            'discount_piasters' => (int) $order->coupon_discount_piasters,
            'status' => 'reserved',
        ]);
    }

    public function commitPromotions(): void
    {
        $order = $this->boundOrder;
        if ($order === null) {
            return;
        }
        foreach ($order->lines()->get() as $line) {
            if ($line->flash_sale_item_id === null) {
                continue;
            }
            FlashSaleItem::query()
                ->whereKey($line->flash_sale_item_id)
                ->where('qty_reserved', '>=', (int) $line->qty)
                ->update([
                    'qty_reserved' => DB::raw('qty_reserved - '.(int) $line->qty),
                    'qty_sold' => DB::raw('qty_sold + '.(int) $line->qty),
                ]);
        }
        CouponRedemption::query()
            ->where('order_id', $order->id)
            ->where('status', 'reserved')
            ->update(['status' => 'consumed']);
    }

    public function releasePromotions(): void
    {
        $order = $this->boundOrder;
        if ($order === null) {
            return;
        }
        $reservedOnly = $order->status === 'pending_payment';
        foreach ($order->lines()->get() as $line) {
            if ($line->flash_sale_item_id === null) {
                continue;
            }
            if ($reservedOnly) {
                FlashSaleItem::query()
                    ->whereKey($line->flash_sale_item_id)
                    ->where('qty_reserved', '>=', (int) $line->qty)
                    ->update(['qty_reserved' => DB::raw('GREATEST(qty_reserved - '.(int) $line->qty.', 0)')]);
            } else {
                FlashSaleItem::query()
                    ->whereKey($line->flash_sale_item_id)
                    ->where('qty_sold', '>=', (int) $line->qty)
                    ->update(['qty_sold' => DB::raw('GREATEST(qty_sold - '.(int) $line->qty.', 0)')]);
            }
        }
        CouponRedemption::query()
            ->where('order_id', $order->id)
            ->whereIn('status', ['reserved', 'consumed'])
            ->update(['status' => 'released']);
    }

    public function assertCanAdd(int $variantId, int $qty): void
    {
        $deal = $this->dealsFor([$variantId])[$variantId] ?? null;
        if (! $deal instanceof FlashSaleItem) {
            return;
        }
        if ($deal->sold_out_behavior === 'show_sold_out' && $deal->remaining() <= 0) {
            throw $this->flashLimit();
        }
        if ($deal->max_per_customer !== null && $qty > (int) $deal->max_per_customer && $this->customerId === null && $this->guestMobile === null) {
            return;
        }
    }

    public function flashToday(): array
    {
        $sales = Cache::remember('marketing:flash-today', 60, fn () => $this->buildFlashToday());
        $now = now(config('store.timezone'))->toIso8601String();
        foreach ($sales as $index => $sale) {
            $sales[$index]['server_now'] = $now;
        }

        return $sales;
    }

    public function banners(): array
    {
        return Cache::remember('marketing:banners', 60, function () {
            $now = now();

            return Banner::query()
                ->where('is_active', true)
                ->where(function ($query) use ($now) {
                    $query->whereNull('starts_at')->orWhere('starts_at', '<=', $now);
                })
                ->where(function ($query) use ($now) {
                    $query->whereNull('ends_at')->orWhere('ends_at', '>=', $now);
                })
                ->orderBy('sort_order')
                ->get()
                ->map(fn (Banner $banner) => $banner->toPublic())
                ->all();
        });
    }

    public function overlayCard(array $card): array
    {
        $best = null;
        foreach ($this->flashToday() as $sale) {
            foreach ($sale['products'] as $product) {
                if (! in_array($product['variant_id'], $card['variant_ids'] ?? [], true)) {
                    continue;
                }
                if ($best !== null && $product['sale_price_piasters'] >= $best['sale_price_piasters']) {
                    continue;
                }
                $best = [
                    'id' => $sale['id'],
                    'name' => $sale['name'],
                    'ends_at' => $sale['ends_at_utc'],
                    'server_now' => now()->utc()->toJSON(),
                    'sale_price_piasters' => $product['sale_price_piasters'],
                    'remaining_qty' => $product['remaining_qty'],
                    'sold_out' => $product['remaining_qty'] <= 0,
                ];
            }
        }
        $card['flash'] = $best;

        return $card;
    }

    /**
     * @param  list<int>  $variantIds
     * @return array<int, FlashSaleItem>
     */
    private function dealsFor(array $variantIds): array
    {
        if ($variantIds === []) {
            return [];
        }
        $now = now();
        $items = FlashSaleItem::query()
            ->with(['sale', 'variant'])
            ->whereIn('product_variant_id', $variantIds)
            ->whereHas('sale', function ($query) use ($now) {
                $query->whereNull('stopped_at')
                    ->whereNotIn('status', ['draft', 'ended'])
                    ->where('starts_at', '<=', $now)
                    ->where('ends_at', '>', $now);
            })
            ->orderBy('id')
            ->get();

        $chosen = [];
        foreach ($items as $item) {
            $variantId = (int) $item->product_variant_id;
            $current = $chosen[$variantId] ?? null;
            if (! $current instanceof FlashSaleItem) {
                $chosen[$variantId] = $item;

                continue;
            }
            $base = (int) $item->variant?->price_piasters;
            if ($base === 0) {
                continue;
            }
            if ($this->salePrice($base, $item) < $this->salePrice($base, $current)) {
                $chosen[$variantId] = $item;
            }
        }

        return $chosen;
    }

    private function salePrice(int $base, FlashSaleItem $item): int
    {
        if ($item->discount_type === 'percent') {
            return intdiv($base * (10000 - (int) $item->percent_bp), 10000);
        }

        return min($base, (int) $item->sale_price_piasters);
    }

    /**
     * @param  list<array<string, mixed>>  $priced
     */
    private function resolveCoupon(array $priced): ?Coupon
    {
        if ($this->couponCode === null) {
            return null;
        }
        $coupon = Coupon::query()->with('scopes')->where('code_norm', self::normalizeCode($this->couponCode))->first();
        if ($coupon === null || ! $coupon->is_active || now()->lt($coupon->starts_at) || now()->gt($coupon->ends_at)) {
            throw new BusinessException('coupon_invalid', [
                'ar' => 'الكوبون غير صالح',
                'en' => 'The coupon is not valid',
            ], 422, 'coupon_code');
        }
        if (! $this->withinLimits($coupon)) {
            throw new BusinessException('coupon_invalid', [
                'ar' => 'الكوبون استُهلك',
                'en' => 'The coupon has been used up',
            ], 422, 'coupon_code');
        }
        foreach ($priced as $row) {
            if ($row['flash_sale_item_id'] === null) {
                continue;
            }
            $sale = $row['deal'] instanceof FlashSaleItem ? $row['deal']->sale : null;
            $blocked = ! $coupon->combinable_with_flash || ($sale && ! $sale->allow_coupons);
            if ($blocked) {
                throw new BusinessException('coupon_not_combinable', [
                    'ar' => 'الكوبون لا يُجمع مع عرض الفلاش',
                    'en' => 'The coupon cannot be combined with the flash sale',
                ], 422, 'coupon_code');
            }
        }

        return $coupon;
    }

    private function withinLimits(Coupon $coupon): bool
    {
        $active = CouponRedemption::query()->where('coupon_id', $coupon->id)->whereIn('status', ['reserved', 'consumed']);
        if ($coupon->usage_limit !== null && (clone $active)->count() >= (int) $coupon->usage_limit) {
            return false;
        }
        if ($coupon->usage_limit_per_customer === null || ($this->customerId === null && $this->guestMobile === null)) {
            return true;
        }
        $mine = (clone $active)->where(function ($query) {
            if ($this->customerId !== null) {
                $query->orWhere('customer_id', $this->customerId);
            }
            if ($this->guestMobile !== null) {
                $query->orWhere('guest_mobile', $this->guestMobile);
            }
        })->count();

        return $mine < (int) $coupon->usage_limit_per_customer;
    }

    /**
     * @param  array<string, mixed>  $row
     */
    private function eligible(Coupon $coupon, array $row): bool
    {
        $scopes = $coupon->scopes;
        if ($scopes->isEmpty()) {
            return true;
        }
        $hit = function ($scope) use ($row): bool {
            $id = (int) $scope->scope_id;

            return match ($scope->scope_type) {
                'product' => (int) ($row['product_id'] ?? 0) === $id,
                'brand' => (int) ($row['brand_id'] ?? 0) === $id,
                'category' => (int) ($row['category_id'] ?? 0) === $id || $this->parentCategoryId($row['category_id'] ?? null) === $id,
                default => false,
            };
        };
        foreach ($scopes->where('mode', 'exclude') as $scope) {
            if ($hit($scope)) {
                return false;
            }
        }
        $includes = $scopes->where('mode', 'include');
        if ($includes->isEmpty()) {
            return true;
        }
        foreach ($includes as $scope) {
            if ($hit($scope)) {
                return true;
            }
        }

        return false;
    }

    private function parentCategoryId(int|string|null $categoryId): ?int
    {
        if ($categoryId === null) {
            return null;
        }
        $parent = Category::query()->whereKey($categoryId)->value('parent_id');

        return $parent !== null ? (int) $parent : null;
    }

    /**
     * @param  list<int>  $bases
     * @return list<int>
     */
    private function distribute(int $discount, array $bases): array
    {
        $shares = array_fill(0, count($bases), 0);
        $total = array_sum($bases);
        if ($discount <= 0 || $total <= 0) {
            return $shares;
        }
        $discount = min($discount, $total);
        $used = 0;
        $eligible = [];
        foreach ($bases as $index => $base) {
            if ($base <= 0) {
                continue;
            }
            $shares[$index] = intdiv($base * $discount, $total);
            $used += $shares[$index];
            $eligible[] = $index;
        }
        usort($eligible, fn (int $a, int $b) => $bases[$b] <=> $bases[$a]);
        $left = $discount - $used;
        while ($left > 0) {
            $moved = false;
            foreach ($eligible as $index) {
                if ($left === 0) {
                    break;
                }
                if ($shares[$index] < $bases[$index]) {
                    $shares[$index]++;
                    $left--;
                    $moved = true;
                }
            }
            if (! $moved) {
                break;
            }
        }

        return $shares;
    }

    private function guardCustomerCap(FlashSaleItem $item, OrderLine $line, Order $order): void
    {
        if ($item->max_per_customer === null) {
            return;
        }
        $customerId = $order->customer_id ?: $this->customerId;
        $mobile = $order->guest_mobile ?: $this->guestMobile;
        if ($customerId === null && $mobile === null) {
            return;
        }
        $already = (int) OrderLine::query()
            ->where('flash_sale_item_id', $item->id)
            ->where('order_id', '!=', $order->id)
            ->whereHas('order', function ($query) use ($customerId, $mobile) {
                $query->whereIn('status', [
                    'pending_payment', 'confirmed', 'being_prepared', 'out_for_delivery', 'delivered', 'return_requested', 'returned',
                ])->where(function ($inner) use ($customerId, $mobile) {
                    if ($customerId !== null) {
                        $inner->orWhere('customer_id', $customerId);
                    }
                    if ($mobile !== null) {
                        $inner->orWhere('guest_mobile', $mobile);
                    }
                });
            })
            ->sum('qty');
        if ($already + (int) $line->qty > (int) $item->max_per_customer) {
            throw $this->flashLimit();
        }
    }

    private function buildFlashToday(): array
    {
        $now = now();
        $zone = config('store.timezone');
        $sales = FlashSale::query()
            ->with(['items.variant.product'])
            ->whereNull('stopped_at')
            ->whereNotIn('status', ['draft', 'ended'])
            ->where('starts_at', '<=', $now)
            ->where('ends_at', '>', $now)
            ->orderBy('id')
            ->get();

        $payload = [];
        foreach ($sales as $sale) {
            $products = [];
            foreach ($sale->items as $item) {
                $remaining = $item->remaining();
                if ($remaining <= 0 && $item->sold_out_behavior === 'revert_price') {
                    continue;
                }
                $variant = $item->variant;
                if ($variant === null || $variant->product === null) {
                    continue;
                }
                $base = (int) $variant->price_piasters;
                $products[] = [
                    'variant_id' => $variant->id,
                    'product_id' => $variant->product_id,
                    'name' => $variant->product->namePair(),
                    'original_price_piasters' => $base,
                    'sale_price_piasters' => $this->salePrice($base, $item),
                    'remaining_qty' => $remaining,
                ];
            }
            $payload[] = [
                'id' => $sale->id,
                'name' => BilingualData::pair($sale->name_ar, $sale->name_en),
                'starts_at' => $sale->starts_at->copy()->timezone($zone)->toIso8601String(),
                'ends_at' => $sale->ends_at->copy()->timezone($zone)->toIso8601String(),
                'ends_at_utc' => $sale->ends_at->utc()->toJSON(),
                'server_now' => now($zone)->toIso8601String(),
                'products' => $products,
            ];
        }

        return $payload;
    }

    private function flashLimit(): BusinessException
    {
        return new BusinessException('flash_limit', [
            'ar' => 'كمية العرض غير متاحة',
            'en' => 'The flash sale quantity is not available',
        ], 409);
    }
}
