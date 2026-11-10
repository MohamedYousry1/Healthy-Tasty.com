<?php

namespace App\Modules\Catalog\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Modules\Catalog\Models\Brand;
use App\Modules\Catalog\Models\Category;
use App\Modules\Catalog\Models\Product;
use App\Modules\Catalog\Models\ProductImage;
use App\Modules\Catalog\Models\ProductVariant;
use App\Modules\Catalog\Services\CatalogReader;
use App\Modules\Catalog\Services\ProductWriter;
use App\Shared\Http\ApiResponse;
use App\Shared\Http\BusinessException;
use App\Shared\Locale\BilingualData;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;

class CatalogAdminController extends Controller
{
    public function categories(): JsonResponse
    {
        $rows = Category::query()->orderBy('sort_order')->get();

        return ApiResponse::ok($rows->map(fn (Category $category) => $this->categoryCard($category))->all());
    }

    public function storeCategory(Request $request, CatalogReader $catalog): JsonResponse
    {
        $category = Category::store($request->all());
        $catalog->bump();

        return ApiResponse::ok($this->categoryCard($category), status: 201);
    }

    public function updateCategory(Request $request, int $id, CatalogReader $catalog): JsonResponse
    {
        $category = Category::query()->findOrFail($id);
        $name = BilingualData::requireBoth($request->input('name', ['ar' => $category->name_ar, 'en' => $category->name_en]), 'name');
        $parentId = $request->exists('parent_id') ? $request->input('parent_id') : $category->parent_id;
        if ($parentId) {
            $parent = Category::query()->findOrFail($parentId);
            if ($parent->parent_id !== null || (int) $parentId === (int) $category->id) {
                throw new BusinessException('validation_error', [
                    'ar' => 'التصنيف لا يتجاوز مستويين',
                    'en' => 'Categories are limited to two levels',
                ], 422, 'parent_id');
            }
        }
        $category->update([
            'parent_id' => $parentId,
            'name_ar' => $name['ar'],
            'name_en' => $name['en'],
            'name_ar_norm' => \App\Shared\Locale\ArabicNormalizer::normalize($name['ar']),
            'name_en_norm' => \App\Shared\Locale\ArabicNormalizer::normalize($name['en']),
            'slug' => $request->input('slug', $category->slug),
            'sort_order' => $request->input('sort_order', $category->sort_order),
            'is_active' => $request->has('is_active') ? $request->boolean('is_active') : $category->is_active,
        ]);
        $catalog->bump();

        return ApiResponse::ok($this->categoryCard($category->fresh()));
    }

    public function deleteCategory(int $id, CatalogReader $catalog): JsonResponse
    {
        $category = Category::query()->findOrFail($id);
        if ($category->children()->exists() || Product::query()->where('category_id', $category->id)->exists()) {
            throw new BusinessException('conflict', [
                'ar' => 'التصنيف مستخدم',
                'en' => 'Category is still in use',
            ], 409);
        }
        $category->delete();
        $catalog->bump();

        return ApiResponse::ok(null);
    }

    public function brands(): JsonResponse
    {
        return ApiResponse::ok(Brand::query()->get()->map(fn (Brand $brand) => $this->brandCard($brand))->all());
    }

    public function storeBrand(Request $request, CatalogReader $catalog): JsonResponse
    {
        $brand = Brand::store($request->all());
        $catalog->bump();

        return ApiResponse::ok($this->brandCard($brand), status: 201);
    }

    public function updateBrand(Request $request, int $id, CatalogReader $catalog): JsonResponse
    {
        $brand = Brand::query()->findOrFail($id);
        $name = BilingualData::requireBoth($request->input('name'), 'name');
        $brand->update([
            'name_ar' => $name['ar'],
            'name_en' => $name['en'],
            'name_ar_norm' => \App\Shared\Locale\ArabicNormalizer::normalize($name['ar']),
            'name_en_norm' => \App\Shared\Locale\ArabicNormalizer::normalize($name['en']),
            'slug' => $request->input('slug', $brand->slug),
            'is_active' => $request->boolean('is_active', $brand->is_active),
        ]);
        $catalog->bump();

        return ApiResponse::ok($this->brandCard($brand->fresh()));
    }

    public function deleteBrand(int $id, CatalogReader $catalog): JsonResponse
    {
        $brand = Brand::query()->findOrFail($id);
        if (Product::query()->where('brand_id', $brand->id)->exists()) {
            throw new BusinessException('conflict', ['ar' => 'البراند مستخدم', 'en' => 'Brand is still in use'], 409);
        }
        $brand->delete();
        $catalog->bump();

        return ApiResponse::ok(null);
    }

    public function allergens(CatalogReader $catalog): JsonResponse
    {
        return ApiResponse::ok($catalog->allergens());
    }

    public function dietaryTags(CatalogReader $catalog): JsonResponse
    {
        return ApiResponse::ok($catalog->dietaryTags());
    }

    public function products(Request $request): JsonResponse
    {
        $query = Product::query()->with('variants')->orderByDesc('id');
        if ($request->filled('status')) {
            $query->where('status', $request->query('status'));
        }
        if ($request->filled('q')) {
            $term = \App\Shared\Locale\ArabicNormalizer::normalize((string) $request->query('q'));
            $query->where(fn ($inner) => $inner->where('name_ar_norm', 'like', '%'.$term.'%')->orWhere('name_en_norm', 'like', '%'.$term.'%'));
        }
        $page = $query->paginate(min(100, max(1, (int) $request->query('per_page', 20))));

        return ApiResponse::ok(collect($page->items())->map(fn (Product $product) => $this->productCard($product))->all(), [
            'page' => $page->currentPage(),
            'per_page' => $page->perPage(),
            'total' => $page->total(),
            'last_page' => $page->lastPage(),
        ]);
    }

    public function storeProduct(Request $request, ProductWriter $writer): JsonResponse
    {
        $product = $writer->create($request->all(), $request->user()?->id);

        return ApiResponse::ok($this->productCard($product), status: 201);
    }

    public function showProduct(int $id): JsonResponse
    {
        return ApiResponse::ok($this->productCard(Product::query()->findOrFail($id)));
    }

    public function updateProduct(Request $request, int $id, ProductWriter $writer): JsonResponse
    {
        $product = $writer->update(Product::query()->findOrFail($id), $request->all(), $request->user()?->id);

        return ApiResponse::ok($this->productCard($product));
    }

    public function destroyProduct(int $id, ProductWriter $writer): JsonResponse
    {
        $product = Product::query()->findOrFail($id);
        $result = $writer->hideOrDelete($product);

        return ApiResponse::ok(['status' => $result]);
    }

    public function storeImage(Request $request, int $id): JsonResponse
    {
        $product = Product::query()->findOrFail($id);
        $data = $request->validate([
            'file' => ['required', 'file', 'max:5120', 'mimes:jpeg,jpg,png,webp'],
            'alt_ar' => ['nullable', 'string'],
            'alt_en' => ['nullable', 'string'],
            'product_variant_id' => ['nullable', 'integer'],
        ]);
        $path = $data['file']->store('products/'.$product->id, 'public');
        $image = $product->images()->create([
            'path' => $path,
            'alt_ar' => $data['alt_ar'] ?? null,
            'alt_en' => $data['alt_en'] ?? null,
            'product_variant_id' => $data['product_variant_id'] ?? null,
            'sort_order' => (int) $product->images()->count(),
        ]);

        return ApiResponse::ok($this->imageCard($image), status: 201);
    }

    public function updateImage(Request $request, int $id, int $imageId): JsonResponse
    {
        $image = ProductImage::query()->where('product_id', $id)->findOrFail($imageId);
        $image->update($request->only(['alt_ar', 'alt_en', 'sort_order']));

        return ApiResponse::ok($this->imageCard($image->fresh()));
    }

    public function deleteImage(int $id, int $imageId): JsonResponse
    {
        $image = ProductImage::query()->where('product_id', $id)->findOrFail($imageId);
        Storage::disk('public')->delete($image->path);
        $image->delete();

        return ApiResponse::ok(null);
    }

    public function storeVariant(Request $request, int $id, ProductWriter $writer): JsonResponse
    {
        $variant = $writer->createVariant(Product::query()->findOrFail($id), $request->all(), $request->user()?->id);

        return ApiResponse::ok($this->variantCard($variant), status: 201);
    }

    public function updateVariant(Request $request, int $id, ProductWriter $writer): JsonResponse
    {
        $variant = $writer->updateVariant(ProductVariant::query()->findOrFail($id), $request->all(), $request->user()?->id);

        return ApiResponse::ok($this->variantCard($variant));
    }

    private function categoryCard(Category $category): array
    {
        return [
            'id' => $category->id,
            'parent_id' => $category->parent_id,
            'name' => BilingualData::pair($category->name_ar, $category->name_en),
            'slug' => $category->slug,
            'sort_order' => $category->sort_order,
            'is_active' => (bool) $category->is_active,
        ];
    }

    private function brandCard(Brand $brand): array
    {
        return [
            'id' => $brand->id,
            'name' => BilingualData::pair($brand->name_ar, $brand->name_en),
            'slug' => $brand->slug,
            'is_active' => (bool) $brand->is_active,
        ];
    }

    private function productCard(Product $product): array
    {
        $product->loadMissing(['variants', 'nutrition', 'certifications', 'allergens', 'dietaryTags']);

        return [
            'id' => $product->id,
            'category_id' => $product->category_id,
            'brand_id' => $product->brand_id,
            'status' => $product->status,
            'name' => $product->namePair(),
            'description' => BilingualData::pair($product->description_ar, $product->description_en),
            'ingredients' => BilingualData::pair($product->ingredients_ar, $product->ingredients_en),
            'storage' => BilingualData::pair($product->storage_ar, $product->storage_en),
            'country_of_origin' => BilingualData::pair($product->country_of_origin_ar, $product->country_of_origin_en),
            'manufacturer' => BilingualData::pair($product->manufacturer_ar, $product->manufacturer_en),
            'food_authority_license' => $product->food_authority_license,
            'expiry_display' => $product->expiry_display,
            'shelf_life_months' => $product->shelf_life_months,
            'allergen_ids' => $product->allergens->pluck('id')->all(),
            'dietary_tag_ids' => $product->dietaryTags->pluck('id')->all(),
            'certifications' => $product->certifications->map(fn ($row) => ['name' => BilingualData::pair($row->name_ar, $row->name_en)])->all(),
            'variants' => $product->variants->map(fn (ProductVariant $variant) => $this->variantCard($variant))->all(),
        ];
    }

    private function variantCard(ProductVariant $variant): array
    {
        return [
            'id' => $variant->id,
            'sku' => $variant->sku,
            'name' => $variant->namePair(),
            'net_weight_grams' => $variant->net_weight_grams,
            'price_piasters' => (int) $variant->price_piasters,
            'reorder_qty' => (int) $variant->reorder_qty,
            'is_active' => (bool) $variant->is_active,
        ];
    }

    private function imageCard(ProductImage $image): array
    {
        return [
            'id' => $image->id,
            'url' => url('storage/'.$image->path),
            'alt_ar' => $image->alt_ar,
            'alt_en' => $image->alt_en,
            'sort_order' => $image->sort_order,
        ];
    }
}
