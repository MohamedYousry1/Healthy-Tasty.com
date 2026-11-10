<?php

namespace App\Modules\Shipping\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Modules\Shipping\Models\Area;
use App\Modules\Shipping\Models\ShippingRate;
use App\Modules\Shipping\Services\ShippingGateway;
use App\Shared\Http\ApiResponse;
use App\Shared\Http\BusinessException;
use App\Shared\Locale\BilingualData;
use Illuminate\Database\QueryException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;

class ShippingAdminController extends Controller
{
    public function areas(Request $request): JsonResponse
    {
        $query = Area::query()->orderBy('id');
        if ($request->filled('governorate_id')) {
            $query->where('governorate_id', $request->query('governorate_id'));
        }

        return ApiResponse::ok($query->get()->map(fn (Area $area) => $this->areaCard($area))->all());
    }

    public function storeArea(Request $request): JsonResponse
    {
        $name = BilingualData::requireBoth($request->input('name'), 'name');
        $area = Area::query()->create([
            'governorate_id' => $request->input('governorate_id'),
            'name_ar' => $name['ar'],
            'name_en' => $name['en'],
            'is_active' => $request->boolean('is_active', true),
        ]);
        Cache::forget('shipping:governorates');

        return ApiResponse::ok($this->areaCard($area), status: 201);
    }

    public function updateArea(Request $request, int $id): JsonResponse
    {
        $area = Area::query()->findOrFail($id);
        $name = BilingualData::requireBoth($request->input('name', ['ar' => $area->name_ar, 'en' => $area->name_en]), 'name');
        $area->update([
            'name_ar' => $name['ar'],
            'name_en' => $name['en'],
            'is_active' => $request->has('is_active') ? $request->boolean('is_active') : $area->is_active,
        ]);
        Cache::forget('shipping:governorates');

        return ApiResponse::ok($this->areaCard($area->fresh()));
    }

    public function rates(): JsonResponse
    {
        return ApiResponse::ok(ShippingRate::query()->orderBy('id')->get()->map(fn (ShippingRate $rate) => $this->rateCard($rate))->all());
    }

    public function storeRate(Request $request): JsonResponse
    {
        try {
            $rate = ShippingRate::query()->create($this->rateInput($request));
        } catch (QueryException) {
            throw new BusinessException('validation_error', [
                'ar' => 'يوجد سعر لهذه المنطقة',
                'en' => 'A rate already exists for this destination',
            ], 422, 'area_id');
        }
        ShippingGateway::forgetRate((int) $rate->governorate_id, $rate->area_id);

        return ApiResponse::ok($this->rateCard($rate), status: 201);
    }

    public function updateRate(Request $request, int $id): JsonResponse
    {
        $rate = ShippingRate::query()->findOrFail($id);
        $rate->update($this->rateInput($request, $rate));
        ShippingGateway::forgetRate((int) $rate->governorate_id, $rate->area_id);

        return ApiResponse::ok($this->rateCard($rate->fresh()));
    }

    private function rateInput(Request $request, ?ShippingRate $current = null): array
    {
        return [
            'governorate_id' => $request->input('governorate_id', $current?->governorate_id),
            'area_id' => $request->exists('area_id') ? $request->input('area_id') : $current?->area_id,
            'fee_piasters' => $request->input('fee_piasters', $current?->fee_piasters),
            'eta_min_days' => $request->input('eta_min_days', $current?->eta_min_days),
            'eta_max_days' => $request->input('eta_max_days', $current?->eta_max_days),
            'is_active' => $request->has('is_active') ? $request->boolean('is_active') : ($current?->is_active ?? true),
        ];
    }

    private function areaCard(Area $area): array
    {
        return [
            'id' => $area->id,
            'governorate_id' => $area->governorate_id,
            'name' => BilingualData::pair($area->name_ar, $area->name_en),
            'is_active' => (bool) $area->is_active,
        ];
    }

    private function rateCard(ShippingRate $rate): array
    {
        return [
            'id' => $rate->id,
            'governorate_id' => $rate->governorate_id,
            'area_id' => $rate->area_id,
            'fee_piasters' => (int) $rate->fee_piasters,
            'eta_min_days' => (int) $rate->eta_min_days,
            'eta_max_days' => (int) $rate->eta_max_days,
            'is_active' => (bool) $rate->is_active,
        ];
    }
}
