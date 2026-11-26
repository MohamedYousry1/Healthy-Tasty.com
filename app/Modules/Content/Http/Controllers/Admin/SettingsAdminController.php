<?php

namespace App\Modules\Content\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Modules\Content\Models\StoreSetting;
use App\Shared\Http\ApiResponse;
use App\Shared\Locale\BilingualData;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;

class SettingsAdminController extends Controller
{
    public function show(): JsonResponse
    {
        return ApiResponse::ok($this->card(StoreSetting::current()));
    }

    public function update(Request $request): JsonResponse
    {
        $settings = StoreSetting::current();
        $name = $request->has('store_name') ? BilingualData::requireBoth($request->input('store_name'), 'store_name') : null;
        $settings->update([
            'store_name_ar' => $name['ar'] ?? $settings->store_name_ar,
            'store_name_en' => $name['en'] ?? $settings->store_name_en,
            'phone' => $request->exists('phone') ? $request->input('phone') : $settings->phone,
            'email' => $request->exists('email') ? $request->input('email') : $settings->email,
            'whatsapp' => $request->exists('whatsapp') ? $request->input('whatsapp') : $settings->whatsapp,
            'free_shipping_threshold_piasters' => $request->exists('free_shipping_threshold_piasters') ? $request->input('free_shipping_threshold_piasters') : $settings->free_shipping_threshold_piasters,
            'reservation_minutes' => $request->input('reservation_minutes', $settings->reservation_minutes),
            'return_window_hours' => $request->input('return_window_hours', $settings->return_window_hours),
            'cod_enabled' => $request->has('cod_enabled') ? $request->boolean('cod_enabled') : $settings->cod_enabled,
            'paymob_enabled' => $request->has('paymob_enabled') ? $request->boolean('paymob_enabled') : $settings->paymob_enabled,
            'tax_rate_bp' => $request->input('tax_rate_bp', $settings->tax_rate_bp),
        ]);
        Cache::forget('store:public');
        Cache::forget('content:contact');

        return ApiResponse::ok($this->card($settings->fresh()));
    }

    private function card(StoreSetting $settings): array
    {
        return [
            'store_name' => BilingualData::pair($settings->store_name_ar, $settings->store_name_en),
            'currency' => $settings->currency,
            'phone' => $settings->phone,
            'email' => $settings->email,
            'whatsapp' => $settings->whatsapp,
            'free_shipping_threshold_piasters' => $settings->free_shipping_threshold_piasters === null ? null : (int) $settings->free_shipping_threshold_piasters,
            'reservation_minutes' => (int) $settings->reservation_minutes,
            'return_window_hours' => (int) $settings->return_window_hours,
            'cod_enabled' => (bool) $settings->cod_enabled,
            'paymob_enabled' => (bool) $settings->paymob_enabled,
            'tax_rate_bp' => (int) $settings->tax_rate_bp,
        ];
    }
}
