<?php

namespace App\Modules\Marketing\Http\Controllers\Public;

use App\Http\Controllers\Controller;
use App\Modules\Marketing\Services\MarketingGateway;
use App\Shared\Http\ApiResponse;
use Illuminate\Http\JsonResponse;

class MarketingController extends Controller
{
    public function flashToday(MarketingGateway $marketing): JsonResponse
    {
        $sales = $marketing->flashToday();
        foreach ($sales as $index => $sale) {
            unset($sales[$index]['ends_at_utc']);
        }

        return ApiResponse::ok($sales);
    }

    public function banners(MarketingGateway $marketing): JsonResponse
    {
        return ApiResponse::ok($marketing->banners());
    }
}
