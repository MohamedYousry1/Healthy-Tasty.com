<?php

use App\Modules\Payments\Http\Controllers\Public\PaymobWebhookController;
use Illuminate\Support\Facades\Route;

Route::post('/payments/paymob/webhook', PaymobWebhookController::class)->middleware('throttle:webhook');
