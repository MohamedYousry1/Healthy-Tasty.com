<?php

namespace App\Modules\Shipping\Http\Controllers\Public;

use App\Http\Controllers\Controller;
use App\Modules\Shipping\Models\Governorate;
use App\Shared\Http\ApiResponse;
use App\Shared\Locale\BilingualData;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Cache;

class GovernorateController extends Controller
{
    public function index(): JsonResponse
    {
        $rows = Cache::remember('shipping:governorates', 86400, function () {
            return Governorate::query()->where('is_active', true)->with(['areas' => fn ($query) => $query->where('is_active', true)])->orderBy('name_en')->get()->map(function (Governorate $governorate) {
                return [
                    'id' => $governorate->id,
                    'code' => $governorate->code,
                    'name' => BilingualData::pair($governorate->name_ar, $governorate->name_en),
                    'areas' => $governorate->areas->map(fn ($area) => [
                        'id' => $area->id,
                        'name' => BilingualData::pair($area->name_ar, $area->name_en),
                    ])->all(),
                ];
            })->all();
        });

        return ApiResponse::ok($rows);
    }
}
