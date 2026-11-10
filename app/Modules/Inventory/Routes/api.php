<?php

use App\Modules\Inventory\Http\Controllers\Admin\InventoryAdminController;
use Illuminate\Support\Facades\Route;

Route::middleware(['auth:admin', 'ability:admin', 'permission:inventory.manage,admin'])->group(function () {
    Route::get('/admin/variants/{id}/batches', [InventoryAdminController::class, 'batches'])->whereNumber('id');
    Route::post('/admin/variants/{id}/batches', [InventoryAdminController::class, 'storeBatch'])->whereNumber('id');
    Route::patch('/admin/batches/{id}', [InventoryAdminController::class, 'updateBatch'])->whereNumber('id');
    Route::post('/admin/batches/{id}/movements', [InventoryAdminController::class, 'storeMovement'])->whereNumber('id');
    Route::get('/admin/stock-movements', [InventoryAdminController::class, 'movements']);
});
