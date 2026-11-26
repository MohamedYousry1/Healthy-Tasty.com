<?php

use App\Modules\Catalog\Http\Controllers\Admin\CatalogAdminController;
use App\Modules\Catalog\Http\Controllers\Admin\ProductExchangeController;
use App\Modules\Catalog\Http\Controllers\Public\CatalogController;
use Illuminate\Support\Facades\Route;

Route::get('/categories', [CatalogController::class, 'categories']);
Route::get('/brands', [CatalogController::class, 'brands']);
Route::get('/products', [CatalogController::class, 'products']);
Route::get('/products/{id}', [CatalogController::class, 'show'])->whereNumber('id');
Route::get('/search/suggestions', [CatalogController::class, 'suggestions'])->middleware('throttle:suggestions');

Route::middleware(['auth:admin', 'ability:admin', 'permission:catalog.manage,admin'])->group(function () {
    Route::get('/admin/categories', [CatalogAdminController::class, 'categories']);
    Route::post('/admin/categories', [CatalogAdminController::class, 'storeCategory']);
    Route::patch('/admin/categories/{id}', [CatalogAdminController::class, 'updateCategory'])->whereNumber('id');
    Route::delete('/admin/categories/{id}', [CatalogAdminController::class, 'deleteCategory'])->whereNumber('id');
    Route::get('/admin/brands', [CatalogAdminController::class, 'brands']);
    Route::post('/admin/brands', [CatalogAdminController::class, 'storeBrand']);
    Route::patch('/admin/brands/{id}', [CatalogAdminController::class, 'updateBrand'])->whereNumber('id');
    Route::delete('/admin/brands/{id}', [CatalogAdminController::class, 'deleteBrand'])->whereNumber('id');
    Route::get('/admin/allergens', [CatalogAdminController::class, 'allergens']);
    Route::get('/admin/dietary-tags', [CatalogAdminController::class, 'dietaryTags']);
    Route::get('/admin/products', [CatalogAdminController::class, 'products']);
    Route::post('/admin/products/import', [ProductExchangeController::class, 'import']);
    Route::get('/admin/products/export', [ProductExchangeController::class, 'export']);
    Route::post('/admin/products', [CatalogAdminController::class, 'storeProduct']);
    Route::get('/admin/products/{id}', [CatalogAdminController::class, 'showProduct'])->whereNumber('id');
    Route::patch('/admin/products/{id}', [CatalogAdminController::class, 'updateProduct'])->whereNumber('id');
    Route::delete('/admin/products/{id}', [CatalogAdminController::class, 'destroyProduct'])->whereNumber('id');
    Route::post('/admin/products/{id}/images', [CatalogAdminController::class, 'storeImage'])->whereNumber('id');
    Route::patch('/admin/products/{id}/images/{imageId}', [CatalogAdminController::class, 'updateImage'])->whereNumber('id');
    Route::delete('/admin/products/{id}/images/{imageId}', [CatalogAdminController::class, 'deleteImage'])->whereNumber('id');
    Route::post('/admin/products/{id}/variants', [CatalogAdminController::class, 'storeVariant'])->whereNumber('id');
    Route::patch('/admin/variants/{id}', [CatalogAdminController::class, 'updateVariant'])->whereNumber('id');
});
