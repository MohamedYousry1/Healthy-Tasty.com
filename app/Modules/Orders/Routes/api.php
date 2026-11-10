<?php

use App\Modules\Orders\Http\Controllers\Admin\OrderAdminController;
use App\Modules\Orders\Http\Controllers\Public\OrderController;
use Illuminate\Support\Facades\Route;

Route::post('/orders', [OrderController::class, 'store'])->middleware('throttle:orders');
Route::get('/orders/track', [OrderController::class, 'track']);
Route::post('/orders/{number}/cancellations', [OrderController::class, 'cancelGuest']);

Route::middleware(['auth:customer', 'ability:customer'])->group(function () {
    Route::get('/customer/orders', [OrderController::class, 'mine']);
    Route::get('/customer/orders/{number}', [OrderController::class, 'show']);
    Route::post('/customer/orders/{number}/cancellations', [OrderController::class, 'cancel']);
    Route::post('/customer/orders/{number}/returns', [OrderController::class, 'returnOrder']);
});

Route::middleware(['auth:admin', 'ability:admin', 'permission:orders.manage,admin'])->group(function () {
    Route::get('/admin/orders', [OrderAdminController::class, 'index']);
    Route::get('/admin/orders/{number}', [OrderAdminController::class, 'show']);
    Route::patch('/admin/orders/{number}/status', [OrderAdminController::class, 'status']);
    Route::patch('/admin/orders/{number}/tracking', [OrderAdminController::class, 'tracking']);
    Route::post('/admin/orders/{number}/notes', [OrderAdminController::class, 'note']);
    Route::post('/admin/return-requests/{id}/decision', [OrderAdminController::class, 'decide'])->whereNumber('id');
    Route::get('/admin/orders/{number}/invoice', [OrderAdminController::class, 'invoice']);
    Route::get('/admin/orders/{number}/waybill', [OrderAdminController::class, 'waybill']);
});

Route::patch('/admin/orders/{number}/cod-collected', [OrderAdminController::class, 'collectCod'])
    ->middleware(['auth:admin', 'ability:admin', 'permission:payments.view,admin']);
