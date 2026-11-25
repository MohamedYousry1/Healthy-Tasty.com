<?php

use App\Modules\Cart\Http\Controllers\Public\CartController;
use Illuminate\Support\Facades\Route;

Route::post('/cart', [CartController::class, 'store']);
Route::get('/cart', [CartController::class, 'show']);
Route::post('/cart/items', [CartController::class, 'storeItem']);
Route::patch('/cart/items/{id}', [CartController::class, 'updateItem'])->whereNumber('id');
Route::delete('/cart/items/{id}', [CartController::class, 'deleteItem'])->whereNumber('id');
Route::post('/cart/shipping-quote', [CartController::class, 'quote']);
Route::post('/cart/coupon', [CartController::class, 'applyCoupon']);
Route::delete('/cart/coupon', [CartController::class, 'removeCoupon']);
