<?php

namespace App\Modules\Catalog\Services;

use App\Modules\Catalog\Models\Product;
use App\Modules\Catalog\Models\ProductCertification;
use App\Modules\Catalog\Models\ProductVariant;
use App\Modules\Inventory\Models\Batch;
use App\Modules\Orders\Models\OrderLine;
use App\Shared\Http\BusinessException;
use App\Shared\Locale\ArabicNormalizer;
use App\Shared\Locale\BilingualData;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

final class ProductWriter
{
    public function __construct(private CatalogReader $catalog) {}

    public function create(array $input, ?int $adminId): Product
    {
        return DB::transaction(function () use ($input, $adminId) {
            $product = Product::query()->create($this->attributes($input));
            $this->syncRelations($product, $input);
            foreach ($input['variants'] ?? [] as $variant) {
                $this->createVariant($product, $variant, $adminId);
            }
            $this->catalog->forgetProduct($product->id);

            return $product->fresh(['variants', 'nutrition', 'certifications', 'allergens', 'dietaryTags']);
        });
    }

    public function import(array $input): Product
    {
        return DB::transaction(function () use ($input) {
            $product = Product::query()->create($this->attributes($input));
            $this->syncRelations($product, $input);
            foreach ($input['variants'] ?? [] as $variant) {
                $name = BilingualData::requireBoth($variant['name'] ?? null, 'name');
                $product->variants()->create([
                    'sku' => $variant['sku'],
                    'name_ar' => $name['ar'],
                    'name_en' => $name['en'],
                    'net_weight_grams' => $variant['net_weight_grams'] ?? null,
                    'price_piasters' => (int) $variant['price_piasters'],
                    'reorder_qty' => (int) ($variant['reorder_qty'] ?? 0),
                    'is_active' => $variant['is_active'] ?? true,
                ]);
            }
            Cache::forget('catalog:product:'.$product->id);

            return $product->fresh(['variants', 'nutrition', 'allergens', 'dietaryTags']);
        });
    }

    public function update(Product $product, array $input, ?int $adminId): Product
    {
        return DB::transaction(function () use ($product, $input, $adminId) {
            $product->update($this->attributes($input, $product));
            $this->syncRelations($product, $input);
            foreach ($input['variants'] ?? [] as $variant) {
                if (! empty($variant['id'])) {
                    $model = $product->variants()->findOrFail($variant['id']);
                    $this->updateVariant($model, $variant, $adminId);
                } else {
                    $this->createVariant($product, $variant, $adminId);
                }
            }
            $this->catalog->forgetProduct($product->id);

            return $product->fresh(['variants', 'nutrition', 'certifications', 'allergens', 'dietaryTags']);
        });
    }

    public function createVariant(Product $product, array $input, ?int $adminId): ProductVariant
    {
        $name = BilingualData::requireBoth($input['name'] ?? null, 'name');
        $variant = $product->variants()->create([
            'sku' => $input['sku'],
            'name_ar' => $name['ar'],
            'name_en' => $name['en'],
            'net_weight_grams' => $input['net_weight_grams'] ?? null,
            'price_piasters' => (int) $input['price_piasters'],
            'reorder_qty' => (int) ($input['reorder_qty'] ?? 0),
            'is_active' => $input['is_active'] ?? true,
        ]);
        $this->catalog->forgetProduct($product->id);

        return $variant;
    }

    public function updateVariant(ProductVariant $variant, array $input, ?int $adminId): ProductVariant
    {
        $name = isset($input['name']) ? BilingualData::requireBoth($input['name'], 'name') : null;
        $price = array_key_exists('price_piasters', $input) ? (int) $input['price_piasters'] : (int) $variant->price_piasters;
        if ($price !== (int) $variant->price_piasters) {
            DB::table('variant_price_logs')->insert([
                'product_variant_id' => $variant->id,
                'admin_id' => $adminId,
                'old_price_piasters' => $variant->price_piasters,
                'new_price_piasters' => $price,
                'created_at' => now(),
            ]);
        }
        $variant->update([
            'sku' => $input['sku'] ?? $variant->sku,
            'name_ar' => $name['ar'] ?? $variant->name_ar,
            'name_en' => $name['en'] ?? $variant->name_en,
            'net_weight_grams' => $input['net_weight_grams'] ?? $variant->net_weight_grams,
            'price_piasters' => $price,
            'reorder_qty' => $input['reorder_qty'] ?? $variant->reorder_qty,
            'is_active' => $input['is_active'] ?? $variant->is_active,
        ]);
        Cache::forget('catalog:qty:'.$variant->id);
        $this->catalog->forgetProduct($variant->product_id);

        return $variant->fresh();
    }

    public function hideOrDelete(Product $product): string
    {
        $variantIds = $product->variants()->pluck('id');
        $referenced = OrderLine::query()->whereIn('product_variant_id', $variantIds)->exists()
            || Batch::query()->whereIn('product_variant_id', $variantIds)->exists();
        if ($referenced) {
            $product->update(['status' => 'hidden']);
            $this->catalog->forgetProduct($product->id);

            return 'hidden';
        }
        $id = $product->id;
        $product->delete();
        $this->catalog->forgetProduct($id);

        return 'deleted';
    }

    private function attributes(array $input, ?Product $current = null): array
    {
        $name = BilingualData::requireBoth($input['name'] ?? ($current ? ['ar' => $current->name_ar, 'en' => $current->name_en] : null), 'name');
        $description = BilingualData::optional($input['description'] ?? null);
        $ingredients = BilingualData::optional($input['ingredients'] ?? null);
        $storage = BilingualData::optional($input['storage'] ?? null);
        $origin = BilingualData::optional($input['country_of_origin'] ?? null);
        $manufacturer = BilingualData::optional($input['manufacturer'] ?? null);
        $metaTitle = BilingualData::optional($input['meta_title'] ?? null);
        $metaDescription = BilingualData::optional($input['meta_description'] ?? null);
        $pick = function (?array $pair, string $side, ?string $fallback): ?string { // pair is the  array of new values, side is the side of the pair to pick, fallback is the old value to return if the pair is null
            return $pair === null ? $fallback : ($pair[$side] ?? $fallback);
        };

        return [
            'category_id' => $input['category_id'] ?? $current?->category_id,
            'brand_id' => $input['brand_id'] ?? $current?->brand_id,
            'status' => $input['status'] ?? $current?->status ?? 'draft',
            'name_ar' => $name['ar'],
            'name_en' => $name['en'],
            'name_ar_norm' => ArabicNormalizer::normalize($name['ar']),
            'name_en_norm' => ArabicNormalizer::normalize($name['en']),
            'description_ar' => $pick($description, 'ar', $current?->description_ar),
            'description_en' => $pick($description, 'en', $current?->description_en),
            'ingredients_ar' => $pick($ingredients, 'ar', $current?->ingredients_ar),
            'ingredients_en' => $pick($ingredients, 'en', $current?->ingredients_en),
            'ingredients_ar_norm' => $ingredients ? ArabicNormalizer::normalize($ingredients['ar']) : $current?->ingredients_ar_norm,
            'ingredients_en_norm' => $ingredients ? ArabicNormalizer::normalize($ingredients['en']) : $current?->ingredients_en_norm,
            'storage_ar' => $pick($storage, 'ar', $current?->storage_ar),
            'storage_en' => $pick($storage, 'en', $current?->storage_en),
            'country_of_origin_ar' => $pick($origin, 'ar', $current?->country_of_origin_ar),
            'country_of_origin_en' => $pick($origin, 'en', $current?->country_of_origin_en),
            'manufacturer_ar' => $pick($manufacturer, 'ar', $current?->manufacturer_ar),
            'manufacturer_en' => $pick($manufacturer, 'en', $current?->manufacturer_en),
            'food_authority_license' => $input['food_authority_license'] ?? $current?->food_authority_license,
            'expiry_display' => $input['expiry_display'] ?? $current?->expiry_display ?? 'nearest_batch',
            'shelf_life_months' => $input['shelf_life_months'] ?? $current?->shelf_life_months,
            'meta_title_ar' => $pick($metaTitle, 'ar', $current?->meta_title_ar),
            'meta_title_en' => $pick($metaTitle, 'en', $current?->meta_title_en),
            'meta_description_ar' => $pick($metaDescription, 'ar', $current?->meta_description_ar),
            'meta_description_en' => $pick($metaDescription, 'en', $current?->meta_description_en),
        ];
    }

    private function syncRelations(Product $product, array $input): void
    {
        if (array_key_exists('allergen_ids', $input)) {
            $product->allergens()->sync($input['allergen_ids'] ?? []);
        }
        if (array_key_exists('dietary_tag_ids', $input)) {
            $product->dietaryTags()->sync($input['dietary_tag_ids'] ?? []);
        }
        if (array_key_exists('certifications', $input)) {
            $product->certifications()->delete();
            foreach ($input['certifications'] ?? [] as $row) {
                $name = BilingualData::requireBoth($row['name'] ?? null, 'certifications');
                ProductCertification::query()->create([
                    'product_id' => $product->id,
                    'name_ar' => $name['ar'],
                    'name_en' => $name['en'],
                ]);
            }
        }
        if (array_key_exists('nutrition', $input) && is_array($input['nutrition'])) {
            $nutrition = $input['nutrition'];
            $payload = [
                'serving_size' => $nutrition['serving_size'] ?? 0,
                'serving_unit' => $nutrition['serving_unit'] ?? 'g',
            ];
            foreach (['per_100', 'per_serving'] as $prefix) {
                foreach (['calories', 'protein', 'carbs', 'sugar', 'fat', 'fiber', 'sodium'] as $nutrient) {
                    $payload[$prefix.'_'.$nutrient] = $nutrition[$prefix][$nutrient] ?? 0;
                }
            }
            $product->nutrition()->updateOrCreate(['product_id' => $product->id], $payload);
        }
    }
}
