<?php

namespace App\Modules\Inventory\Services;

use App\Modules\Inventory\Models\Batch;
use App\Modules\Inventory\Models\StocktakeLine;
use App\Modules\Inventory\Models\StocktakeSession;
use App\Shared\Http\BusinessException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

final class StocktakeService
{
    public function open(int $adminId): StocktakeSession
    {
        return StocktakeSession::query()->create([
            'status' => 'open',
            'admin_id' => $adminId,
        ]);
    }

    public function record(StocktakeSession $session, array $lines): StocktakeSession
    {
        if ($session->status !== 'open') {
            throw new BusinessException('invalid_status_transition', [
                'ar' => 'جلسة الجرد مغلقة',
                'en' => 'The stocktake is not open',
            ], 409);
        }

        DB::transaction(function () use ($session, $lines) {
            foreach ($lines as $line) {
                $batch = Batch::query()->find($line['batch_id'] ?? 0);
                if ($batch === null) {
                    throw new BusinessException('validation_error', [
                        'ar' => 'الدفعة غير موجودة',
                        'en' => 'Batch was not found',
                    ], 422, 'batch_id');
                }
                StocktakeLine::query()->updateOrCreate(
                    ['stocktake_session_id' => $session->id, 'batch_id' => $batch->id],
                    [
                        'counted_qty' => (int) $line['counted_qty'],
                        'system_qty' => (int) $batch->qty_on_hand,
                    ],
                );
            }
        });

        return $session->fresh('lines');
    }

    public function post(StocktakeSession $session, int $adminId): StocktakeSession
    {
        if ($session->status !== 'open') {
            throw new BusinessException('invalid_status_transition', [
                'ar' => 'جلسة الجرد مرحّلة',
                'en' => 'The stocktake is already posted',
            ], 409);
        }

        return DB::transaction(function () use ($session, $adminId) {
            $locked = StocktakeSession::query()->whereKey($session->id)->lockForUpdate()->firstOrFail();
            if ($locked->status !== 'open') {
                throw new BusinessException('invalid_status_transition', [
                    'ar' => 'جلسة الجرد مرحّلة',
                    'en' => 'The stocktake is already posted',
                ], 409);
            }
            foreach ($locked->lines()->get() as $line) {
                $batch = Batch::query()->whereKey($line->batch_id)->lockForUpdate()->first();
                if ($batch === null) {
                    throw new BusinessException('invalid_status_transition', [
                        'ar' => 'الدفعة لم تعد موجودة',
                        'en' => 'The batch no longer exists',
                    ], 409);
                }
                $delta = (int) $line->counted_qty - (int) $line->system_qty;
                if ($delta === 0) {
                    continue;
                }
                $next = (int) $batch->qty_on_hand + $delta;
                if ($next < (int) $batch->qty_reserved) {
                    throw new BusinessException('invalid_status_transition', [
                        'ar' => 'الكمية المعدودة أقل من المحجوز',
                        'en' => 'Counted quantity is below the reserved quantity',
                    ], 409);
                }
                $batch->update(['qty_on_hand' => $next]);
                $batch->movements()->create([
                    'product_variant_id' => $batch->product_variant_id,
                    'type' => 'adjustment',
                    'qty_delta' => $delta,
                    'admin_id' => $adminId,
                    'note' => 'stocktake '.$locked->id,
                    'created_at' => now(),
                ]);
                Cache::forget('catalog:qty:'.$batch->product_variant_id);
            }
            $locked->update(['status' => 'posted', 'posted_at' => now()]);

            return $locked->fresh('lines');
        });
    }

    public function card(StocktakeSession $session): array
    {
        $session->loadMissing('lines');

        return [
            'id' => $session->id,
            'status' => $session->status,
            'admin_id' => (int) $session->admin_id,
            'posted_at' => $session->posted_at?->utc()->format('Y-m-d\TH:i:s\Z'),
            'lines' => $session->lines->map(fn (StocktakeLine $line) => [
                'batch_id' => (int) $line->batch_id,
                'counted_qty' => (int) $line->counted_qty,
                'system_qty' => (int) $line->system_qty,
            ])->all(),
        ];
    }
}
