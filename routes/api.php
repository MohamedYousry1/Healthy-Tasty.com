<?php

use App\Shared\Http\ApiResponse;
use Illuminate\Support\Facades\Route;

Route::get('/health', fn () => ApiResponse::ok(['status' => 'ok']));

foreach ([
    'Identity',
    'Catalog',
    'Inventory',
    'Shipping',
    'Cart',
    'Orders',
    'Payments',
    'Content',
    'Marketing',
    'Reporting',
] as $module) {
    require app_path("Modules/{$module}/Routes/api.php");
}
