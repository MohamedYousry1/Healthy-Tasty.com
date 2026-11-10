<?php

namespace App\Modules\Payments\Http\Controllers\Public;

use App\Http\Controllers\Controller;
use App\Modules\Payments\Actions\HandlePaymobWebhook;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class PaymobWebhookController extends Controller
{
    public function __invoke(Request $request, HandlePaymobWebhook $action): JsonResponse
    {
        return $action($request);
    }
}
