<?php

use App\Modules\Identity\Http\Controllers\Admin\AdminAuthController;
use App\Modules\Identity\Http\Controllers\Admin\CustomerAdminController;
use App\Modules\Identity\Http\Controllers\Public\AuthController;
use App\Modules\Identity\Http\Controllers\Public\CustomerController;
use Illuminate\Support\Facades\Route;

Route::post('/auth/register', [AuthController::class, 'register'])->middleware('throttle:auth');
Route::post('/auth/login', [AuthController::class, 'login'])->middleware('throttle:auth');
Route::post('/auth/google', [AuthController::class, 'google'])->middleware('throttle:auth');
Route::get('/auth/email/verify/{id}/{hash}', [AuthController::class, 'verifyEmail'])
    ->whereNumber('id')
    ->middleware(['signed', 'throttle:6,1'])
    ->name('customer.verification.verify');
Route::post('/auth/forgot-password', [AuthController::class, 'forgot'])->middleware('throttle:auth');
Route::post('/auth/reset-password', [AuthController::class, 'reset'])->middleware('throttle:auth');

Route::middleware(['auth:customer', 'ability:customer'])->group(function () {
    Route::post('/auth/logout', [AuthController::class, 'logout']);
    Route::post('/auth/email/resend', [AuthController::class, 'resendVerification'])->middleware('throttle:6,1');
    Route::get('/customer/me', [CustomerController::class, 'show']);
    Route::patch('/customer/me', [CustomerController::class, 'update']);
    Route::get('/customer/addresses', [CustomerController::class, 'addresses']);
    Route::post('/customer/addresses', [CustomerController::class, 'storeAddress']);
    Route::patch('/customer/addresses/{id}', [CustomerController::class, 'updateAddress'])->whereNumber('id');
    Route::delete('/customer/addresses/{id}', [CustomerController::class, 'deleteAddress'])->whereNumber('id');
});

Route::post('/admin/auth/login', [AdminAuthController::class, 'login'])->middleware('throttle:auth');

Route::middleware(['auth:admin', 'ability:admin'])->group(function () {
    Route::post('/admin/auth/logout', [AdminAuthController::class, 'logout']);
    Route::get('/admin/me', [AdminAuthController::class, 'me']);
});

Route::middleware(['auth:admin', 'ability:admin', 'permission:orders.manage,admin'])->group(function () {
    Route::get('/admin/customers', [CustomerAdminController::class, 'index']);
    Route::get('/admin/customers/{id}', [CustomerAdminController::class, 'show'])->whereNumber('id');
});