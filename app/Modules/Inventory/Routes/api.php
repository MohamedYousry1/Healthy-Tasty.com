<?php

use App\Modules\Inventory\Http\Controllers\Admin\InventoryAdminController;
use App\Modules\Inventory\Http\Controllers\Admin\StockAdminController;
use Illuminate\Support\Facades\Route;

Route::middleware(['auth:admin', 'ability:admin', 'permission:inventory.manage,admin'])->group(function () {
    Route::get('/admin/variants/{id}/batches', [InventoryAdminController::class, 'batches'])->whereNumber('id');
    Route::post('/admin/variants/{id}/batches', [InventoryAdminController::class, 'storeBatch'])->whereNumber('id');
    Route::patch('/admin/batches/{id}', [InventoryAdminController::class, 'updateBatch'])->whereNumber('id');
    Route::post('/admin/batches/{id}/movements', [InventoryAdminController::class, 'storeMovement'])->whereNumber('id');
    Route::get('/admin/stock-movements', [InventoryAdminController::class, 'movements']);
    Route::get('/admin/notifications', [StockAdminController::class, 'notifications']);
    Route::patch('/admin/notifications/{id}/read', [StockAdminController::class, 'readNotification'])->whereNumber('id');
    Route::post('/admin/stocktakes', [StockAdminController::class, 'openStocktake']);
    Route::post('/admin/stocktakes/{id}/lines', [StockAdminController::class, 'storeLines'])->whereNumber('id');
    Route::post('/admin/stocktakes/{id}/post', [StockAdminController::class, 'postStocktake'])->whereNumber('id');
});
