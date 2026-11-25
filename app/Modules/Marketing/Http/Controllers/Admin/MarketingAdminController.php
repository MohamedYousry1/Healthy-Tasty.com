<?php

namespace App\Modules\Marketing\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Modules\Catalog\Services\CatalogReader;
use App\Modules\Inventory\Services\InventoryGateway;
use App\Modules\Marketing\Models\Banner;
use App\Modules\Marketing\Models\Coupon;
use App\Modules\Marketing\Models\CouponRedemption;
use App\Modules\Marketing\Models\FlashSale;
use App\Modules\Marketing\Models\FlashSaleItem;
use App\Modules\Marketing\Services\MarketingGateway;
use App\Modules\Orders\Models\OrderLine;
use App\Shared\Http\ApiResponse;
use App\Shared\Http\BusinessException;
use App\Shared\Locale\BilingualData;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

class MarketingAdminController extends Controller
{
    public function __construct(
        private CatalogReader $catalog,
        private InventoryGateway $inventory,
    ) {}

    public function coupons(Request $request): JsonResponse
    {
        $page = Coupon::query()->with('scopes')->orderByDesc('id')->paginate(min(100, max(1, (int) $request->query('per_page', 20))));

        return ApiResponse::paginated($page->through(fn(Coupon $coupon) => $this->couponCard($coupon)));
    }

    public function storeCoupon(Request $request): JsonResponse
    {
        $coupon = DB::transaction(fn() => $this->saveCoupon(new Coupon, $this->couponInput($request)));

        return ApiResponse::ok($this->couponCard($coupon), status: 201);
    }

    public function showCoupon(int $id): JsonResponse
    {
        return ApiResponse::ok($this->couponCard(Coupon::query()->with('scopes')->findOrFail($id)));
    }

    public function updateCoupon(Request $request, int $id): JsonResponse
    {
        $coupon = Coupon::query()->findOrFail($id);
        $saved = DB::transaction(fn() => $this->saveCoupon($coupon, $this->couponInput($request)));

        return ApiResponse::ok($this->couponCard($saved));
    }

    public function duplicateCoupon(Request $request, int $id): JsonResponse
    {
        $data = $request->validate(['code' => ['required', 'string', 'max:50']]);
        $source = Coupon::query()->with('scopes')->findOrFail($id);
        $norm = MarketingGateway::normalizeCode($data['code']);
        $this->uniqueCode($norm);
        $copy = $source->replicate(['code', 'code_norm']);
        $copy->code = trim($data['code']);
        $copy->code_norm = $norm;
        $copy->save();
        foreach ($source->scopes as $scope) {
            $copy->scopes()->create($scope->only(['mode', 'scope_type', 'scope_id']));
        }

        return ApiResponse::ok($this->couponCard($copy->load('scopes')), status: 201);
    }

    /**
     * Report one coupon from consumed redemptions.
     * Totals are read from the order snapshot columns, not from the current product price.
     */
    public function couponReport(int $id): JsonResponse
    {
        Coupon::query()->findOrFail($id);
        $rows = CouponRedemption::query()->with('order')->where('coupon_id', $id)->where('status', 'consumed')->get();
        $discount = 0;
        $sales = 0;
        foreach ($rows as $row) {
            if ($row->order === null) {
                continue;
            }
            $discount += (int) $row->order->coupon_discount_piasters;
            $sales += (int) $row->order->total_piasters;
        }

        return ApiResponse::ok([
            'uses' => $rows->count(),
            'discount_total_piasters' => $discount,
            'sales_total_piasters' => $sales,
        ]);
    }

    public function flashSales(): JsonResponse
    {
        $rows = FlashSale::query()->with('items')->orderByDesc('id')->get()->map(fn(FlashSale $sale) => $this->flashCard($sale))->all();

        return ApiResponse::ok($rows);
    }

    public function storeFlashSale(Request $request): JsonResponse
    {
        $sale = DB::transaction(fn() => $this->saveFlash(new FlashSale, $this->flashInput($request)));
        $this->published();

        return ApiResponse::ok($this->flashCard($sale), status: 201);
    }

    public function showFlashSale(int $id): JsonResponse
    {
        return ApiResponse::ok($this->flashCard(FlashSale::query()->with('items')->findOrFail($id)));
    }

    public function updateFlashSale(Request $request, int $id): JsonResponse
    {
        $sale = FlashSale::query()->findOrFail($id);
        $saved = DB::transaction(fn() => $this->saveFlash($sale, $this->flashInput($request)));
        $this->published();

        return ApiResponse::ok($this->flashCard($saved));
    }

    public function stopFlashSale(int $id): JsonResponse
    {
        $sale = FlashSale::query()->with('items')->findOrFail($id);
        $sale->update(['stopped_at' => now(), 'status' => 'ended']);
        $this->published();

        return ApiResponse::ok($this->flashCard($sale->fresh('items')));
    }

    /**
     * Report one flash sale from its order lines.
     * Sold quantity and revenue come from the order snapshot columns.
     * Pending Paymob quantity stays in qty_reserved and is excluded from qty_sold.
     */
    public function flashReport(int $id): JsonResponse
    {
        $sale = FlashSale::query()->with('items')->findOrFail($id);
        $counted = ['confirmed', 'being_prepared', 'out_for_delivery', 'delivered', 'return_requested', 'returned'];
        $items = [];
        $sold = 0;
        $remaining = 0;
        $revenue = 0;
        foreach ($sale->items as $item) {
            $lines = OrderLine::query()
                ->where('flash_sale_item_id', $item->id)
                ->whereHas('order', fn($query) => $query->whereIn('status', $counted))
                ->get();
            $itemSold = (int) $lines->sum('qty');
            $itemRevenue = (int) $lines->sum(fn(OrderLine $line) => (int) $line->unit_sale_price_piasters * (int) $line->qty);
            $itemRemaining = max(0, (int) $item->qty_allocated - $itemSold - (int) $item->qty_reserved);
            $items[] = [
                'variant_id' => (int) $item->product_variant_id,
                'qty_sold' => $itemSold,
                'qty_remaining' => $itemRemaining,
                'revenue_piasters' => $itemRevenue,
            ];
            $sold += $itemSold;
            $remaining += $itemRemaining;
            $revenue += $itemRevenue;
        }

        return ApiResponse::ok([
            'qty_sold' => $sold,
            'qty_remaining' => $remaining,
            'revenue_piasters' => $revenue,
            'items' => $items,
        ]);
    }

    public function banners(): JsonResponse
    {
        $rows = Banner::query()->orderBy('sort_order')->get()->map(fn(Banner $banner) => $banner->toAdmin())->all();

        return ApiResponse::ok($rows);
    }

    public function storeBanner(Request $request): JsonResponse
    {
        $data = $this->bannerInput($request, true);
        $path = $request->file('image')->store('banners', 'public');
        $banner = Banner::query()->create([
            'image_path' => $path,
            'alt_ar' => $data['alt_ar'],
            'alt_en' => $data['alt_en'],
            'link_url' => $data['link_url'],
            'sort_order' => $data['sort_order'],
            'starts_at' => $data['starts_at'],
            'ends_at' => $data['ends_at'],
            'is_active' => $data['is_active'],
        ]);
        Cache::forget('marketing:banners');

        return ApiResponse::ok($banner->toAdmin(), status: 201);
    }

    public function updateBanner(Request $request, int $id): JsonResponse
    {
        $banner = Banner::query()->findOrFail($id);
        $data = $this->bannerInput($request, false);
        if ($request->hasFile('image')) {
            $data['image_path'] = $request->file('image')->store('banners', 'public');
        }
        $banner->update(array_filter($data, fn($value) => $value !== null));
        Cache::forget('marketing:banners');

        return ApiResponse::ok($banner->fresh()->toAdmin());
    }

    public function deleteBanner(int $id): JsonResponse
    {
        Banner::query()->findOrFail($id)->delete();
        Cache::forget('marketing:banners');

        return ApiResponse::ok(null);
    }

    /**
     * @return array<string, mixed>
     */
    private function couponInput(Request $request): array
    {
        $data = $request->validate([
            'code' => ['required', 'string', 'max:50'],
            'internal_description' => ['nullable', 'string'],
            'type' => ['required', 'in:percent,fixed,free_shipping'],
            'percent_bp' => ['nullable', 'integer', 'min:1', 'max:10000'],
            'value_piasters' => ['nullable', 'integer', 'min:0'],
            'max_discount_piasters' => ['nullable', 'integer', 'min:0'],
            'min_subtotal_piasters' => ['nullable', 'integer', 'min:0'],
            'starts_at' => ['required', 'date'],
            'ends_at' => ['required', 'date', 'after:starts_at'],
            'usage_limit' => ['nullable', 'integer', 'min:1'],
            'usage_limit_per_customer' => ['nullable', 'integer', 'min:1'],
            'combinable_with_flash' => ['nullable', 'boolean'],
            'is_active' => ['nullable', 'boolean'],
            'scopes' => ['nullable', 'array'],
            'scopes.*.mode' => ['required', 'in:include,exclude'],
            'scopes.*.scope_type' => ['required', 'in:product,category,brand'],
            'scopes.*.scope_id' => ['required', 'integer', 'min:1'],
        ]);
        if ($data['type'] === 'percent' && empty($data['percent_bp'])) {
            throw new BusinessException('validation_error', [
                'ar' => 'نسبة الكوبون مطلوبة',
                'en' => 'Coupon percent is required',
            ], 422, 'percent_bp');
        }
        if ($data['type'] === 'fixed' && ! isset($data['value_piasters'])) {
            throw new BusinessException('validation_error', [
                'ar' => 'قيمة الكوبون مطلوبة',
                'en' => 'Coupon value is required',
            ], 422, 'value_piasters');
        }

        return $data;
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function saveCoupon(Coupon $coupon, array $data): Coupon
    {
        $norm = MarketingGateway::normalizeCode($data['code']);
        $this->uniqueCode($norm, $coupon->id);
        $coupon->fill([
            'code' => trim($data['code']),
            'code_norm' => $norm,
            'internal_description' => $data['internal_description'] ?? null,
            'type' => $data['type'],
            'value_piasters' => $data['value_piasters'] ?? null,
            'percent_bp' => $data['percent_bp'] ?? null,
            'max_discount_piasters' => $data['max_discount_piasters'] ?? null,
            'min_subtotal_piasters' => $data['min_subtotal_piasters'] ?? 0,
            'starts_at' => $data['starts_at'],
            'ends_at' => $data['ends_at'],
            'usage_limit' => $data['usage_limit'] ?? null,
            'usage_limit_per_customer' => $data['usage_limit_per_customer'] ?? null,
            'combinable_with_flash' => (bool) ($data['combinable_with_flash'] ?? false),
            'is_active' => (bool) ($data['is_active'] ?? true),
        ])->save();
        $coupon->scopes()->delete();
        foreach ($data['scopes'] ?? [] as $scope) {
            $coupon->scopes()->create($scope);
        }

        return $coupon->load('scopes');
    }

    private function uniqueCode(string $norm, ?int $ignoreId = null): void
    {
        $query = Coupon::query()->where('code_norm', $norm);
        if ($ignoreId !== null) {
            $query->whereKeyNot($ignoreId);
        }
        if ($query->exists()) {
            throw new BusinessException('validation_error', [
                'ar' => 'الكود مستخدم',
                'en' => 'The code is already used',
            ], 422, 'code');
        }
    }

    /**
     * @return array<string, mixed>
     */
    private function couponCard(Coupon $coupon): array
    {
        return [
            'id' => $coupon->id,
            'code' => $coupon->code,
            'internal_description' => $coupon->internal_description,
            'type' => $coupon->type,
            'percent_bp' => $coupon->percent_bp !== null ? (int) $coupon->percent_bp : null,
            'value_piasters' => $coupon->value_piasters !== null ? (int) $coupon->value_piasters : null,
            'max_discount_piasters' => $coupon->max_discount_piasters !== null ? (int) $coupon->max_discount_piasters : null,
            'min_subtotal_piasters' => (int) $coupon->min_subtotal_piasters,
            'starts_at' => $coupon->starts_at->toIso8601String(),
            'ends_at' => $coupon->ends_at->toIso8601String(),
            'usage_limit' => $coupon->usage_limit !== null ? (int) $coupon->usage_limit : null,
            'usage_limit_per_customer' => $coupon->usage_limit_per_customer !== null ? (int) $coupon->usage_limit_per_customer : null,
            'combinable_with_flash' => (bool) $coupon->combinable_with_flash,
            'is_active' => (bool) $coupon->is_active,
            'scopes' => $coupon->scopes->map(fn($scope) => [
                'mode' => $scope->mode,
                'scope_type' => $scope->scope_type,
                'scope_id' => (int) $scope->scope_id,
            ])->all(),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function flashInput(Request $request): array
    {
        $data = $request->validate([
            'name' => ['required', 'array'],
            'description' => ['nullable', 'array'],
            'starts_at' => ['required', 'date'],
            'ends_at' => ['required', 'date', 'after:starts_at'],
            'allow_coupons' => ['nullable', 'boolean'],
            'status' => ['required', 'in:draft,scheduled,active,ended'],
            'items' => ['required', 'array', 'min:1'],
            'items.*.variant_id' => ['required', 'integer', 'exists:product_variants,id'],
            'items.*.discount_type' => ['required', 'in:price,percent'],
            'items.*.sale_price_piasters' => ['nullable', 'integer', 'min:0'],
            'items.*.percent_bp' => ['nullable', 'integer', 'min:1', 'max:10000'],
            'items.*.qty_allocated' => ['required', 'integer', 'min:0'],
            'items.*.max_per_customer' => ['nullable', 'integer', 'min:1'],
            'items.*.sold_out_behavior' => ['required', 'in:revert_price,show_sold_out'],
        ]);
        $data['name'] = BilingualData::requireBoth($data['name'], 'name');
        $data['description'] = BilingualData::optional($data['description'] ?? null);
        foreach ($data['items'] as $index => $item) {
            if ($item['discount_type'] === 'price' && ! isset($item['sale_price_piasters'])) {
                throw new BusinessException('validation_error', [
                    'ar' => 'سعر العرض مطلوب',
                    'en' => 'Sale price is required',
                ], 422, 'items.' . $index . '.sale_price_piasters');
            }
            if ($item['discount_type'] === 'percent' && empty($item['percent_bp'])) {
                throw new BusinessException('validation_error', [
                    'ar' => 'نسبة العرض مطلوبة',
                    'en' => 'Sale percent is required',
                ], 422, 'items.' . $index . '.percent_bp');
            }
        }

        return $data;
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function saveFlash(FlashSale $sale, array $data): FlashSale
    {
        $existing = $sale->exists ? $sale->items()->get()->keyBy('product_variant_id') : collect();
        foreach ($data['items'] as $item) {
            $held = 0;
            $row = $existing->get($item['variant_id']);
            if ($row instanceof FlashSaleItem) {
                $held = (int) $row->qty_sold + (int) $row->qty_reserved;
            }
            $available = $this->inventory->availableQty((int) $item['variant_id']);
            if ((int) $item['qty_allocated'] > $available + $held) {
                throw new BusinessException('validation_error', [
                    'ar' => 'كمية العرض أكبر من المتاح',
                    'en' => 'Allocated quantity is greater than available stock',
                ], 422, 'items');
            }
        }
        $description = $data['description'] ?? null;
        $sale->fill([
            'name_ar' => $data['name']['ar'],
            'name_en' => $data['name']['en'],
            'description_ar' => $description['ar'] ?? null,
            'description_en' => $description['en'] ?? null,
            'starts_at' => $data['starts_at'],
            'ends_at' => $data['ends_at'],
            'allow_coupons' => (bool) ($data['allow_coupons'] ?? true),
            'status' => $data['status'],
        ])->save();

        $kept = [];
        foreach ($data['items'] as $item) {
            $payload = [
                'product_variant_id' => $item['variant_id'],
                'discount_type' => $item['discount_type'],
                'sale_price_piasters' => $item['sale_price_piasters'] ?? null,
                'percent_bp' => $item['percent_bp'] ?? null,
                'qty_allocated' => $item['qty_allocated'],
                'max_per_customer' => $item['max_per_customer'] ?? null,
                'sold_out_behavior' => $item['sold_out_behavior'],
            ];
            $row = $sale->items()->where('product_variant_id', $item['variant_id'])->first();
            if ($row) {
                $row->update($payload);
            } else {
                $row = $sale->items()->create($payload);
            }
            $kept[] = $row->id;
        }
        $sale->items()->whereNotIn('id', $kept)->where('qty_sold', 0)->where('qty_reserved', 0)->delete();

        return $sale->load('items');
    }

    private function flashCard(FlashSale $sale): array
    {
        $zone = config('store.timezone');

        return [
            'id' => $sale->id,
            'name' => BilingualData::pair($sale->name_ar, $sale->name_en),
            'description' => $sale->description_ar === null && $sale->description_en === null
                ? null
                : BilingualData::pair((string) $sale->description_ar, (string) $sale->description_en),
            'starts_at' => $sale->starts_at->copy()->timezone($zone)->toIso8601String(),
            'ends_at' => $sale->ends_at->copy()->timezone($zone)->toIso8601String(),
            'allow_coupons' => (bool) $sale->allow_coupons,
            'status' => $sale->status,
            'stopped_at' => $sale->stopped_at?->copy()->timezone($zone)->toIso8601String(),
            'items' => $sale->items->map(fn(FlashSaleItem $item) => [
                'variant_id' => (int) $item->product_variant_id,
                'discount_type' => $item->discount_type,
                'sale_price_piasters' => $item->sale_price_piasters !== null ? (int) $item->sale_price_piasters : null,
                'percent_bp' => $item->percent_bp !== null ? (int) $item->percent_bp : null,
                'qty_allocated' => (int) $item->qty_allocated,
                'max_per_customer' => $item->max_per_customer !== null ? (int) $item->max_per_customer : null,
                'sold_out_behavior' => $item->sold_out_behavior,
            ])->all(),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function bannerInput(Request $request, bool $creating): array
    {
        $data = $request->validate([
            'image' => [$creating ? 'required' : 'nullable', 'file', 'max:5120', 'mimes:jpeg,jpg,png,webp'],
            'alt_ar' => [$creating ? 'required' : 'nullable', 'string'],
            'alt_en' => [$creating ? 'required' : 'nullable', 'string'],
            'link_url' => ['nullable', 'string', 'max:2048'],
            'sort_order' => ['nullable', 'integer', 'min:0'],
            'starts_at' => ['nullable', 'date'],
            'ends_at' => ['nullable', 'date'],
            'is_active' => ['nullable'],
        ]);

        return [
            'alt_ar' => $data['alt_ar'] ?? null,
            'alt_en' => $data['alt_en'] ?? null,
            'link_url' => $data['link_url'] ?? null,
            'sort_order' => isset($data['sort_order']) ? (int) $data['sort_order'] : ($creating ? 0 : null),
            'starts_at' => $data['starts_at'] ?? null,
            'ends_at' => $data['ends_at'] ?? null,
            'is_active' => array_key_exists('is_active', $data)
                ? filter_var($data['is_active'], FILTER_VALIDATE_BOOLEAN)
                : ($creating ? true : null),
        ];
    }

    private function published(): void
    {
        Cache::forget('marketing:flash-today');
        $this->catalog->bump();
    }
}
