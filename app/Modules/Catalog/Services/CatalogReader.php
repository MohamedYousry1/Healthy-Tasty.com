<?php

namespace App\Modules\Catalog\Services;

use App\Modules\Catalog\Models\Allergen;
use App\Modules\Catalog\Models\Brand;
use App\Modules\Catalog\Models\Category;
use App\Modules\Catalog\Models\DietaryTag;
use App\Modules\Catalog\Models\Product;
use App\Modules\Catalog\Models\ProductVariant;
use App\Modules\Inventory\Services\InventoryGateway;
use App\Modules\Marketing\Services\MarketingGateway;
use App\Shared\Locale\ArabicNormalizer;
use App\Shared\Locale\BilingualData;
use Illuminate\Support\Facades\Cache;

final class CatalogReader
{
    public function __construct(private InventoryGateway $inventory, private MarketingGateway $marketing) {}

    public function categories(): array
    {
        return Cache::remember('catalog:categories', 86400, function () {
            return Category::query()->where('is_active', true)->whereNull('parent_id')->orderBy('sort_order')->get()->map(function (Category $parent) {
                $card = $parent->toCard();
                $card['children'] = Category::query()->where('parent_id', $parent->id)->where('is_active', true)->orderBy('sort_order')->get()->map->toCard()->all();

                return $card;
            })->all();
        });
    }

    public function brands(): array
    {
        return Cache::remember('catalog:brands', 86400, function () {
            return Brand::query()->where('is_active', true)->get()->map(fn(Brand $brand) => [
                'id' => $brand->id,
                'name' => BilingualData::pair($brand->name_ar, $brand->name_en),
                'slug' => $brand->slug,
            ])->all();
        });
    }

    public function allergens(): array
    {
        return Cache::remember('catalog:allergens', 86400, fn() => Allergen::query()->orderBy('code')->get()->map(fn(Allergen $row) => [
            'id' => $row->id,
            'code' => $row->code,
            'name' => BilingualData::pair($row->name_ar, $row->name_en),
        ])->all());
    }

    public function dietaryTags(): array
    {
        return Cache::remember('catalog:dietary-tags', 86400, fn() => DietaryTag::query()->orderBy('code')->get()->map(fn(DietaryTag $row) => [
            'id' => $row->id,
            'code' => $row->code,
            'name' => BilingualData::pair($row->name_ar, $row->name_en),
        ])->all());
    }

    public function version(): int
    {
        return (int) Cache::rememberForever('catalog:version', fn() => 1);
    }

    public function bump(): void
    {
        if (! Cache::has('catalog:version')) {
            Cache::forever('catalog:version', 1);
        }
        Cache::increment('catalog:version');
        Cache::forget('catalog:categories');
        Cache::forget('catalog:brands');
    }

    public function list(array $query): array
    {
        $version = $this->version();
        $normalized = ArabicNormalizer::normalize($query['q'] ?? '');
        $key = sprintf(
            'catalog:products:v%d:q=%s:category=%s:brand=%s:tags=%s:exclude=%s:min=%s:max=%s:sort=%s:page=%s:per_page=%s',
            $version,
            $normalized,
            $query['category_id'] ?? '',
            $query['brand_id'] ?? '',
            implode(',', $query['dietary_tag_ids'] ?? []), // to convert the array of dietary tag ids to a comma separated string
            implode(',', $query['exclude_allergen_ids'] ?? []),
            $query['price_min_piasters'] ?? '',
            $query['price_max_piasters'] ?? '',
            $query['sort'] ?? '',
            $query['page'] ?? 1,
            $query['per_page'] ?? 20,
        );

        $page = Cache::remember($key, 600, fn() => $this->query($query));
        $page['data'] = array_map(fn(array $card) => $this->withQty($card), $page['data']);

        return $page;
    }

    // the method is responsible for implementing the search, filtering and sorting process in the products, and returns the products as pages using Pagination.
    private function query(array $query): array
    {
        $builder = Product::query()->with(['brand', 'category', 'dietaryTags', 'allergens', 'images', 'variants'])->where('status', 'active');
        if (! empty($query['q'])) {
            $term = ArabicNormalizer::normalize($query['q']);
            $builder->where(function ($inner) use ($term, $query) {
                $inner->where('name_ar_norm', 'like', $term . '%')
                    ->orWhere('name_en_norm', 'like', $term . '%')
                    ->orWhere('ingredients_ar_norm', 'like', '%' . $term . '%')
                    ->orWhere('ingredients_en_norm', 'like', '%' . $term . '%')
                    ->orWhereHas('brand', function ($brand) use ($term) {
                        $brand->where('name_ar_norm', 'like', $term . '%')->orWhere('name_en_norm', 'like', $term . '%');
                    })
                    ->orWhereRaw('MATCH(name_ar, name_en, ingredients_ar, ingredients_en) AGAINST (? IN NATURAL LANGUAGE MODE)', [$query['q']]);
            });
        }
        if (! empty($query['category_id'])) {
            $ids = Category::query()
                ->where('id', $query['category_id']) // to get the id of the category
                ->orWhere('parent_id', $query['category_id']) // to get the id of the subcategories
                ->pluck('id');
            $builder->whereIn('category_id', $ids);
        }
        if (! empty($query['brand_id'])) {
            $builder->where('brand_id', $query['brand_id']);
        }
        foreach ($query['dietary_tag_ids'] ?? [] as $tagId) {
            $builder->whereHas('dietaryTags', fn($q) => $q->where('dietary_tags.id', $tagId));
        }
        if (! empty($query['exclude_allergen_ids'])) {
            $builder->whereDoesntHave('allergens', fn($q) => $q->whereIn('allergens.id', $query['exclude_allergen_ids']));
        }
        if (isset($query['price_min_piasters']) || isset($query['price_max_piasters'])) {
            $builder->whereHas('variants', function ($variants) use ($query) {
                if (isset($query['price_min_piasters']) && $query['price_min_piasters'] !== '') {
                    $variants->where('price_piasters', '>=', (int) $query['price_min_piasters']);
                }
                if (isset($query['price_max_piasters']) && $query['price_max_piasters'] !== '') {
                    $variants->where('price_piasters', '<=', (int) $query['price_max_piasters']);
                }
            });
        }
        $sort = $query['sort'] ?? 'newest';
        if ($sort === 'cheapest') {
            $builder->orderBy(
                ProductVariant::query()->select('price_piasters')->whereColumn('product_variants.product_id', 'products.id')->orderBy('price_piasters')->limit(1)
            );
        } elseif ($sort === 'best_selling') {
            $ids = array_values(array_filter(array_map('intval', Cache::get('catalog:best-selling', []))));
            if ($ids !== []) {
                $builder->orderByRaw('FIELD(products.id, ' . implode(',', $ids) . ') = 0, FIELD(products.id, ' . implode(',', $ids) . ')');
            }
        } elseif ($sort === 'rating') {
            $builder->orderByDesc('rating_avg');
        } else {
            $builder->orderByDesc('id');
        }
        $perPage = min(100, max(1, (int) ($query['per_page'] ?? 20)));
        $paginator = $builder->paginate($perPage);
        $data = collect($paginator->items())->map(fn(Product $product) => $this->card($product, false))->all();

        return [
            'data' => $data,
            'meta' => [
                'page' => $paginator->currentPage(),
                'per_page' => $paginator->perPage(),
                'total' => $paginator->total(),
                'last_page' => $paginator->lastPage(),
            ],
        ];
    }

    public function show(int $id): array
    {
        $card = Cache::remember('catalog:product:' . $id, 600, function () use ($id) {
            $product = Product::query()->with(['brand', 'category', 'dietaryTags', 'allergens', 'images', 'variants', 'nutrition', 'certifications'])->where('status', 'active')->findOrFail($id);

            return $this->card($product, true);
        });

        return $this->withQty($card);
    }

    public function suggestions(string $q): array
    {
        $term = ArabicNormalizer::normalize($q);
        if (mb_strlen($term) < 2) {
            return [];
        }

        return Cache::remember('search:suggest:' . $term, 300, function () use ($term) {
            return Product::query()->where('status', 'active')
                ->where(function ($inner) use ($term) {
                    $inner->where('name_ar_norm', 'like', $term . '%')->orWhere('name_en_norm', 'like', $term . '%');
                })
                ->orderBy('name_en')
                ->limit(10)
                ->get()
                ->map(fn(Product $product) => ['id' => $product->id, 'name' => $product->namePair()])
                ->all();
        });
    }

    public function forgetProduct(int $id): void
    {
        Cache::forget('catalog:product:' . $id);
        $this->bump();
    }

    private function card(Product $product, bool $detail): array
    {
        $prices = $product->variants->where('is_active', true)->pluck('price_piasters');
        $image = $product->images->sortBy('sort_order')->first();
        $card = [
            'id' => $product->id,
            'name' => $product->namePair(),
            'brand' => $product->brand ? ['id' => $product->brand->id, 'name' => BilingualData::pair($product->brand->name_ar, $product->brand->name_en)] : null,
            'category' => $product->category ? ['id' => $product->category->id, 'name' => BilingualData::pair($product->category->name_ar, $product->category->name_en)] : null,
            'price_from_piasters' => (int) ($prices->min() ?? 0),
            'available_qty' => 0,
            'nearest_expiry_date' => null,
            'shelf_life_months' => $product->shelf_life_months,
            'dietary_tags' => $product->dietaryTags->map(fn($tag) => ['id' => $tag->id, 'code' => $tag->code, 'name' => BilingualData::pair($tag->name_ar, $tag->name_en)])->all(),
            'allergens' => $product->allergens->map(fn($tag) => ['id' => $tag->id, 'code' => $tag->code, 'name' => BilingualData::pair($tag->name_ar, $tag->name_en)])->all(),
            'image_url' => $image ? url('storage/' . $image->path) : null,
            'flash' => null,
            'rating_avg' => (float) $product->rating_avg,
            'variant_ids' => $product->variants->pluck('id')->all(),
        ];
        if ($detail) {
            $card['description'] = BilingualData::pair($product->description_ar, $product->description_en);
            $card['ingredients'] = BilingualData::pair($product->ingredients_ar, $product->ingredients_en);
            $card['storage'] = BilingualData::pair($product->storage_ar, $product->storage_en);
            $card['country_of_origin'] = BilingualData::pair($product->country_of_origin_ar, $product->country_of_origin_en);
            $card['manufacturer'] = BilingualData::pair($product->manufacturer_ar, $product->manufacturer_en);
            $card['food_authority_license'] = $product->food_authority_license;
            $card['certifications'] = $product->certifications->map(fn($row) => ['name' => BilingualData::pair($row->name_ar, $row->name_en)])->all();
            $card['variants'] = $product->variants->map(fn(ProductVariant $variant) => [
                'id' => $variant->id,
                'sku' => $variant->sku,
                'name' => $variant->namePair(),
                'net_weight_grams' => $variant->net_weight_grams,
                'price_piasters' => (int) $variant->price_piasters,
                'available_qty' => 0,
                'images' => [],
            ])->all();
        }

        return $card;
    }

    private function withQty(array $card): array
    {
        $qty = 0;
        $nearest = null;
        foreach ($card['variant_ids'] as $variantId) {
            $cached = $this->qty((int) $variantId);
            $qty += $cached['available_qty'];
            if ($cached['nearest_expiry'] && ($nearest === null || $cached['nearest_expiry'] < $nearest)) {
                $nearest = $cached['nearest_expiry'];
            }
        }
        if (isset($card['variants'])) {
            foreach ($card['variants'] as $index => $variant) {
                $card['variants'][$index]['available_qty'] = $this->qty((int) $variant['id'])['available_qty'];
            }
        }
        $card['available_qty'] = $qty;
        $card['nearest_expiry_date'] = $nearest;
        $card = $this->marketing->overlayCard($card);
        unset($card['variant_ids']);

        return $card;
    }

    private function qty(int $variantId): array
    {
        return Cache::remember('catalog:qty:' . $variantId, 15, fn() => [
            'available_qty' => $this->inventory->availableQty($variantId),
            'nearest_expiry' => $this->inventory->nearestExpiry($variantId),
        ]);
    }
}
