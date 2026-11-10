<?php

use App\Modules\Content\Http\Controllers\Admin\SettingsAdminController;
use Illuminate\Support\Facades\Route;

Route::middleware(['auth:admin', 'ability:admin', 'permission:settings.manage,admin'])->group(function () {
    Route::get('/admin/settings', [SettingsAdminController::class, 'show']);
    Route::patch('/admin/settings', [SettingsAdminController::class, 'update']);
});
