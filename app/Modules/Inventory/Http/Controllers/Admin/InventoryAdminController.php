<?php

namespace App\Modules\Inventory\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Modules\Inventory\Models\Batch;
use App\Modules\Inventory\Models\StockMovement;
use App\Shared\Http\ApiResponse;
use App\Shared\Http\BusinessException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

class InventoryAdminController extends Controller
{
    public function batches(int $variantId): JsonResponse
    {
        $rows = Batch::query()->where('product_variant_id', $variantId)->orderBy('expires_on')->get();

        return ApiResponse::ok($rows->map(fn (Batch $batch) => $this->card($batch))->all());
    }

    public function storeBatch(Request $request, int $variantId): JsonResponse
    {
        $data = $request->validate([
            'lot_code' => ['required', 'string', 'max:64'],
            'expires_on' => ['required', 'date'],
            'qty_on_hand' => ['required', 'integer', 'min:0'],
            'unit_cost_piasters' => ['required', 'integer', 'min:0'],
        ]);
        $batch = DB::transaction(function () use ($request, $variantId, $data) {
            $batch = Batch::query()->create([
                'product_variant_id' => $variantId,
                'lot_code' => $data['lot_code'],
                'expires_on' => $data['expires_on'],
                'qty_on_hand' => $data['qty_on_hand'],
                'qty_reserved' => 0,
                'unit_cost_piasters' => $data['unit_cost_piasters'],
            ]);
            $this->movement($batch, 'inbound', (int) $data['qty_on_hand'], $request->user()?->id, null);

            return $batch;
        });
        Cache::forget('catalog:qty:'.$variantId);

        return ApiResponse::ok($this->card($batch), status: 201);
    }

    public function updateBatch(Request $request, int $id): JsonResponse
    {
        $batch = Batch::query()->findOrFail($id);
        $data = $request->validate([
            'expires_on' => ['sometimes', 'date'],
            'qty_on_hand' => ['sometimes', 'integer', 'min:0'],
            'unit_cost_piasters' => ['sometimes', 'integer', 'min:0'],
        ]);
        DB::transaction(function () use ($request, $batch, $data) {
            if (array_key_exists('qty_on_hand', $data) && (int) $data['qty_on_hand'] !== (int) $batch->qty_on_hand) {
                $delta = (int) $data['qty_on_hand'] - (int) $batch->qty_on_hand;
                $this->movement($batch, 'adjustment', $delta, $request->user()?->id, null);
            }
            $batch->update($data);
        });
        Cache::forget('catalog:qty:'.$batch->product_variant_id);

        return ApiResponse::ok($this->card($batch->fresh()));
    }

    public function storeMovement(Request $request, int $id): JsonResponse
    {
        $batch = Batch::query()->findOrFail($id);
        $data = $request->validate([
            'type' => ['required', 'in:damaged,adjustment,inbound'],
            'qty_delta' => ['required', 'integer', 'not_in:0'],
            'note' => ['nullable', 'string'],
        ]);
        $next = (int) $batch->qty_on_hand + (int) $data['qty_delta'];
        if ($next < 0) {
            throw new BusinessException('validation_error', [
                'ar' => 'الكمية لا تكفي',
                'en' => 'Quantity would fall below zero',
            ], 422, 'qty_delta');
        }
        DB::transaction(function () use ($request, $batch, $data, $next) {
            $batch->update(['qty_on_hand' => $next]);
            $this->movement($batch, $data['type'], (int) $data['qty_delta'], $request->user()?->id, $data['note'] ?? null);
        });
        Cache::forget('catalog:qty:'.$batch->product_variant_id);

        return ApiResponse::ok($this->card($batch->fresh()), status: 201);
    }

    public function movements(Request $request): JsonResponse
    {
        $query = StockMovement::query()->orderByDesc('id');
        if ($request->filled('product_variant_id')) {
            $query->where('product_variant_id', $request->query('product_variant_id'));
        }
        $page = $query->paginate(min(100, max(1, (int) $request->query('per_page', 20))));

        return ApiResponse::ok($page->items(), [
            'page' => $page->currentPage(),
            'per_page' => $page->perPage(),
            'total' => $page->total(),
            'last_page' => $page->lastPage(),
        ]);
    }

    private function movement(Batch $batch, string $type, int $delta, ?int $adminId, ?string $note): void
    {
        StockMovement::query()->create([
            'batch_id' => $batch->id,
            'product_variant_id' => $batch->product_variant_id,
            'type' => $type,
            'qty_delta' => $delta,
            'admin_id' => $adminId,
            'note' => $note,
            'created_at' => now(),
        ]);
    }

    private function card(Batch $batch): array
    {
        return [
            'id' => $batch->id,
            'product_variant_id' => $batch->product_variant_id,
            'lot_code' => $batch->lot_code,
            'expires_on' => $batch->expires_on?->toDateString(),
            'qty_on_hand' => (int) $batch->qty_on_hand,
            'qty_reserved' => (int) $batch->qty_reserved,
            'unit_cost_piasters' => (int) $batch->unit_cost_piasters,
        ];
    }
}
