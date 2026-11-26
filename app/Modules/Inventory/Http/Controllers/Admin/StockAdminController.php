<?php

namespace App\Modules\Inventory\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Modules\Inventory\Models\AdminNotification;
use App\Modules\Inventory\Models\StocktakeSession;
use App\Modules\Inventory\Services\StocktakeService;
use App\Shared\Http\ApiResponse;
use App\Shared\Http\BusinessException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class StockAdminController extends Controller
{
    public function notifications(Request $request): JsonResponse
    {
        $query = AdminNotification::query()->orderByDesc('id');
        if ($request->has('unread') && $request->boolean('unread')) {
            $query->whereNull('read_at');
        }

        return ApiResponse::ok($query->get()->map->card()->all());
    }

    public function readNotification(int $id): JsonResponse
    {
        $notification = AdminNotification::query()->findOrFail($id);
        $notification->update(['read_at' => now()]);

        return ApiResponse::ok($notification->fresh()->card());
    }

    public function openStocktake(Request $request, StocktakeService $stocktakes): JsonResponse
    {
        $session = $stocktakes->open((int) $request->user()->id);

        return ApiResponse::ok($stocktakes->card($session), [], 201);
    }

    public function storeLines(int $id, Request $request, StocktakeService $stocktakes): JsonResponse
    {
        $lines = $request->input('lines');
        if (! is_array($lines) || $lines === []) {
            throw new BusinessException('validation_error', [
                'ar' => 'بنود الجرد مطلوبة',
                'en' => 'Stocktake lines are required',
            ], 422, 'lines');
        }
        foreach ($lines as $line) {
            if (! is_array($line) || ! isset($line['batch_id'], $line['counted_qty']) || (int) $line['counted_qty'] < 0) {
                throw new BusinessException('validation_error', [
                    'ar' => 'كل بند يحتاج دفعة وكمية معدودة',
                    'en' => 'Each line needs a batch and a counted quantity',
                ], 422, 'lines');
            }
        }
        $session = $stocktakes->record(StocktakeSession::query()->findOrFail($id), $lines);

        return ApiResponse::ok($stocktakes->card($session));
    }

    public function postStocktake(int $id, Request $request, StocktakeService $stocktakes): JsonResponse
    {
        $session = $stocktakes->post(StocktakeSession::query()->findOrFail($id), (int) $request->user()->id);

        return ApiResponse::ok($stocktakes->card($session));
    }
}
