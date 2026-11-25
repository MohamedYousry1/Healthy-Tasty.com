<?php

use App\Modules\Marketing\Http\Controllers\Admin\MarketingAdminController;
use App\Modules\Marketing\Http\Controllers\Public\MarketingController;
use Illuminate\Support\Facades\Route;

Route::get('/flash-sales/today', [MarketingController::class, 'flashToday']);
Route::get('/banners', [MarketingController::class, 'banners']);

Route::middleware(['auth:admin', 'ability:admin', 'permission:marketing.manage,admin'])->group(function () {
    Route::get('/admin/coupons', [MarketingAdminController::class, 'coupons']);
    Route::post('/admin/coupons', [MarketingAdminController::class, 'storeCoupon']);
    Route::get('/admin/coupons/{id}', [MarketingAdminController::class, 'showCoupon'])->whereNumber('id');
    Route::patch('/admin/coupons/{id}', [MarketingAdminController::class, 'updateCoupon'])->whereNumber('id');
    Route::post('/admin/coupons/{id}/duplicate', [MarketingAdminController::class, 'duplicateCoupon'])->whereNumber('id');
    Route::get('/admin/coupons/{id}/report', [MarketingAdminController::class, 'couponReport'])->whereNumber('id');
    Route::get('/admin/flash-sales', [MarketingAdminController::class, 'flashSales']);
    Route::post('/admin/flash-sales', [MarketingAdminController::class, 'storeFlashSale']);
    Route::get('/admin/flash-sales/{id}', [MarketingAdminController::class, 'showFlashSale'])->whereNumber('id');
    Route::patch('/admin/flash-sales/{id}', [MarketingAdminController::class, 'updateFlashSale'])->whereNumber('id');
    Route::post('/admin/flash-sales/{id}/stop', [MarketingAdminController::class, 'stopFlashSale'])->whereNumber('id');
    Route::get('/admin/flash-sales/{id}/report', [MarketingAdminController::class, 'flashReport'])->whereNumber('id');
    Route::get('/admin/banners', [MarketingAdminController::class, 'banners']);
    Route::post('/admin/banners', [MarketingAdminController::class, 'storeBanner']);
    Route::patch('/admin/banners/{id}', [MarketingAdminController::class, 'updateBanner'])->whereNumber('id');
    Route::delete('/admin/banners/{id}', [MarketingAdminController::class, 'deleteBanner'])->whereNumber('id');
});
