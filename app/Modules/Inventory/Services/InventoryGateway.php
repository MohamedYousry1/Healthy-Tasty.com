<?php

namespace App\Modules\Inventory\Services;

use App\Modules\Inventory\Models\Batch;
use App\Modules\Inventory\Models\StockMovement;
use App\Modules\Orders\Models\Order;
use App\Modules\Orders\Models\OrderAllocation;
use App\Modules\Orders\Models\OrderLine;
use App\Shared\Http\BusinessException;
use Illuminate\Support\Facades\DB;

final class InventoryGateway
{
    public function availableQty(int $variantId): int
    {
        return (int) Batch::query()
            ->where('product_variant_id', $variantId)
            ->whereDate('expires_on', '>=', now(config('store.timezone'))->toDateString())
            ->selectRaw('COALESCE(SUM(qty_on_hand - qty_reserved), 0) as available')
            ->value('available');
    }

    public function nearestExpiry(int $variantId): ?string
    {
        $date = Batch::query()
            ->where('product_variant_id', $variantId)
            ->whereDate('expires_on', '>=', now(config('store.timezone'))->toDateString())
            ->whereRaw('qty_on_hand - qty_reserved > 0')
            ->orderBy('expires_on')
            ->value('expires_on');

        return $date ? substr((string) $date, 0, 10) : null;
    }

    public function reserve(OrderLine $line): void
    {
        $today = now(config('store.timezone'))->toDateString();
        $batches = Batch::query()
            ->where('product_variant_id', $line->product_variant_id)
            ->whereDate('expires_on', '>=', $today)
            ->orderBy('expires_on')
            ->lockForUpdate()
            ->get();

        $remaining = $line->qty;
        foreach ($batches as $batch) {
            if ($remaining === 0) {
                break;
            }
            $take = min($remaining, $batch->available());
            if ($take <= 0) {
                continue;
            }
            $updated = Batch::query()
                ->whereKey($batch->id)
                ->whereRaw('qty_on_hand - qty_reserved >= ?', [$take])
                ->update(['qty_reserved' => DB::raw('qty_reserved + '.(int) $take)]);
            if ($updated === 0) {
                continue;
            }
            OrderAllocation::query()->create([
                'order_line_id' => $line->id,
                'batch_id' => $batch->id,
                'qty' => $take,
                'unit_cost_piasters' => $batch->unit_cost_piasters,
                'state' => 'reserved',
            ]);
            $this->movement($batch, 'reserved', $take, $line->order_id);
            $remaining -= $take;
        }

        if ($remaining > 0) {
            throw new BusinessException('stock_unavailable', [
                'ar' => 'الكمية غير متاحة',
                'en' => 'Stock is unavailable',
            ], 409);
        }
    }

    public function commit(Order $order): void
    {
        $lines = $order->lines()->with('allocations')->get();
        foreach ($lines as $line) {
            foreach ($line->allocations as $allocation) {
                if ($allocation->state !== 'reserved') {
                    continue;
                }
                Batch::query()->whereKey($allocation->batch_id)->update([
                    'qty_on_hand' => DB::raw('qty_on_hand - '.(int) $allocation->qty),
                    'qty_reserved' => DB::raw('GREATEST(qty_reserved - '.(int) $allocation->qty.', 0)'),
                ]);
                $allocation->update(['state' => 'committed']);
                $batch = Batch::query()->find($allocation->batch_id);
                $this->movement($batch, 'outbound', $allocation->qty, $order->id);
            }
        }
    }

    public function release(Order $order): void
    {
        $lines = $order->lines()->with('allocations')->get();
        foreach ($lines as $line) {
            foreach ($line->allocations as $allocation) {
                if ($allocation->state === 'released') {
                    continue;
                }
                if ($allocation->state === 'reserved') {
                    Batch::query()->whereKey($allocation->batch_id)->update([
                        'qty_reserved' => DB::raw('GREATEST(qty_reserved - '.(int) $allocation->qty.', 0)'),
                    ]);
                }
                if ($allocation->state === 'committed') {
                    Batch::query()->whereKey($allocation->batch_id)->update([
                        'qty_on_hand' => DB::raw('qty_on_hand + '.(int) $allocation->qty),
                    ]);
                }
                $allocation->update(['state' => 'released']);
                $batch = Batch::query()->find($allocation->batch_id);
                $this->movement($batch, 'released', $allocation->qty, $order->id);
            }
        }
    }

    private function movement(Batch $batch, string $type, int $qty, ?int $orderId): void
    {
        $delta = match ($type) {
            'inbound', 'released' => $qty,
            default => -$qty,
        };
        StockMovement::query()->create([
            'batch_id' => $batch->id,
            'product_variant_id' => $batch->product_variant_id,
            'type' => $type,
            'qty_delta' => $delta,
            'order_id' => $orderId,
            'created_at' => now(),
        ]);
    }
}
