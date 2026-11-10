<?php

use App\Modules\Shipping\Http\Controllers\Admin\ShippingAdminController;
use App\Modules\Shipping\Http\Controllers\Public\GovernorateController;
use Illuminate\Support\Facades\Route;

Route::get('/governorates', [GovernorateController::class, 'index']);

Route::middleware(['auth:admin', 'ability:admin', 'permission:settings.manage,admin'])->group(function () {
    Route::get('/admin/areas', [ShippingAdminController::class, 'areas']);
    Route::post('/admin/areas', [ShippingAdminController::class, 'storeArea']);
    Route::patch('/admin/areas/{id}', [ShippingAdminController::class, 'updateArea'])->whereNumber('id');
    Route::get('/admin/shipping-rates', [ShippingAdminController::class, 'rates']);
    Route::post('/admin/shipping-rates', [ShippingAdminController::class, 'storeRate']);
    Route::patch('/admin/shipping-rates/{id}', [ShippingAdminController::class, 'updateRate'])->whereNumber('id');
});
