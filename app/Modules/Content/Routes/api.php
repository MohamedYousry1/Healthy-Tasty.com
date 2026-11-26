<?php

use App\Modules\Content\Http\Controllers\Admin\ContentAdminController;
use App\Modules\Content\Http\Controllers\Admin\SettingsAdminController;
use App\Modules\Content\Http\Controllers\Public\ContentController;
use Illuminate\Support\Facades\Route;

Route::get('/pages/{key}', [ContentController::class, 'page'])->where('key', 'about|returns|shipping|contact');
Route::get('/faqs', [ContentController::class, 'faqs']);
Route::get('/contact', [ContentController::class, 'contact']);

Route::middleware(['auth:admin', 'ability:admin', 'permission:settings.manage,admin'])->group(function () {
    Route::get('/admin/settings', [SettingsAdminController::class, 'show']);
    Route::patch('/admin/settings', [SettingsAdminController::class, 'update']);
});

Route::middleware(['auth:admin', 'ability:admin', 'permission:content.manage,admin'])->group(function () {
    Route::get('/admin/pages/{key}', [ContentAdminController::class, 'showPage'])->where('key', 'about|returns|shipping|contact');
    Route::patch('/admin/pages/{key}', [ContentAdminController::class, 'updatePage'])->where('key', 'about|returns|shipping|contact');
    Route::get('/admin/faqs', [ContentAdminController::class, 'faqs']);
    Route::post('/admin/faqs', [ContentAdminController::class, 'storeFaq']);
    Route::patch('/admin/faqs/{id}', [ContentAdminController::class, 'updateFaq'])->whereNumber('id');
    Route::delete('/admin/faqs/{id}', [ContentAdminController::class, 'destroyFaq'])->whereNumber('id');
});
