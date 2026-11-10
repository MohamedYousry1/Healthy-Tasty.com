<?php

namespace App\Modules\Shipping\Services;

use App\Modules\Content\Models\StoreSetting;
use App\Modules\Shipping\Models\ShippingRate;
use App\Shared\Http\BusinessException;
use Illuminate\Support\Facades\Cache;

final class ShippingGateway
{
    public function quote(int $governorateId, ?int $areaId, int $merchandiseSubtotal): object
    {
        $areaKey = $areaId ?: 0;
        $cacheKey = "shipping:rate:{$governorateId}:{$areaKey}";
        $rate = Cache::get($cacheKey);
        if (! is_array($rate)) {
            $rate = $this->resolve($governorateId, $areaId);
            if ($rate !== null) {
                Cache::put($cacheKey, $rate, 86400);
            }
        }

        if ($rate === null) {
            throw new BusinessException('validation_error', [
                'ar' => 'لا يوجد سعر شحن لهذا العنوان',
                'en' => 'No shipping rate for this address',
            ], 422, 'governorate_id');
        }

        $settings = Cache::remember('store:public', 86400, function () {
            $row = StoreSetting::current();

            return [
                'free_shipping_threshold_piasters' => $row->free_shipping_threshold_piasters,
                'reservation_minutes' => (int) $row->reservation_minutes,
                'cod_enabled' => (bool) $row->cod_enabled,
                'paymob_enabled' => (bool) $row->paymob_enabled,
            ];
        });
        $threshold = $settings['free_shipping_threshold_piasters'];
        $fee = $rate['fee_piasters'];
        $remaining = null;
        if ($threshold !== null) {
            $threshold = (int) $threshold;
            if ($merchandiseSubtotal >= $threshold) {
                $fee = 0;
                $remaining = 0;
            } else {
                $remaining = $threshold - $merchandiseSubtotal;
            }
        }

        return (object) [
            'shipping_fee_piasters' => $fee,
            'fee_piasters' => $fee,
            'eta_min_days' => $rate['eta_min_days'],
            'eta_max_days' => $rate['eta_max_days'],
            'amount_remaining_for_free_shipping_piasters' => $remaining,
            'total_piasters' => $merchandiseSubtotal + $fee,
        ];
    }

    public static function forgetRate(int $governorateId, ?int $areaId): void
    {
        Cache::forget("shipping:rate:{$governorateId}:".($areaId ?: 0));
        Cache::forget("shipping:rate:{$governorateId}:0");
    }

    private function resolve(int $governorateId, ?int $areaId): ?array
    {
        $query = ShippingRate::query()->where('governorate_id', $governorateId)->where('is_active', true);
        $row = $areaId ? (clone $query)->where('area_id', $areaId)->first() : null;
        $row ??= (clone $query)->whereNull('area_id')->first();
        if ($row === null) {
            return null;
        }

        return [
            'fee_piasters' => (int) $row->fee_piasters,
            'eta_min_days' => (int) $row->eta_min_days,
            'eta_max_days' => (int) $row->eta_max_days,
        ];
    }
}
