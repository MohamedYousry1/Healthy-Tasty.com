<?php

namespace App\Modules\Reporting\Services;

use App\Modules\Catalog\Models\Product;
use App\Modules\Inventory\Models\Batch;
use App\Modules\Inventory\Services\InventoryGateway;
use App\Modules\Orders\Models\Order;
use App\Modules\Orders\Models\ReturnRequest;
use App\Modules\Shipping\Models\ShippingRate;
use App\Shared\Http\BusinessException;
use App\Shared\Locale\BilingualData;
use Carbon\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

final class ReportQuery
{
    private const COUNTED = [
        'confirmed', 'being_prepared', 'out_for_delivery', 'delivered', 'return_requested', 'returned', 'refunded',
    ];

    public function __construct(private InventoryGateway $inventory) {}

    public function overview(string $period): array
    {
        if (! in_array($period, ['today', 'week', 'month'], true)) {
            throw new BusinessException('validation_error', [
                'ar' => 'الفترة غير معروفة',
                'en' => 'Unknown period',
            ], 422, 'period');
        }

        return Cache::remember('reports:overview:'.$period, 60, fn () => $this->buildOverview($period));
    }

    public function sales(?string $from, ?string $to): array
    {
        [$start, $end] = $this->range($from, $to);
        $orders = $this->counted($start, $end);
        $sales = $this->netSales($orders, $start, $end);

        return [
            'sales_piasters' => $sales,
            'profit_piasters' => $sales - $this->cost($orders->pluck('id')->all()),
            'shipping_fee_piasters' => (int) $orders->sum('shipping_fee_piasters'),
        ];
    }

    public function expiry(): array
    {
        $today = now(config('store.timezone'))->toDateString();
        $until = now(config('store.timezone'))->addDays(90)->toDateString();

        return Batch::query()
            ->with('variant')
            ->where('qty_on_hand', '>', 0)
            ->whereDate('expires_on', '>=', $today)
            ->whereDate('expires_on', '<=', $until)
            ->orderBy('expires_on')
            ->get()
            ->map(fn (Batch $batch) => [
                'batch_id' => (int) $batch->id,
                'expires_on' => $batch->expires_on->toDateString(),
                'qty_on_hand' => (int) $batch->qty_on_hand,
            ])
            ->all();
    }

    public function shippingReturns(?string $from, ?string $to): array
    {
        [$start, $end] = $this->range($from, $to);
        $orders = $this->counted($start, $end);
        $returns = ReturnRequest::query()->where('type', 'return');
        if ($start && $end) {
            $returns->whereBetween('created_at', [$start, $end]);
        }

        return [
            'shipping_fee_piasters' => (int) $orders->sum('shipping_fee_piasters'),
            'return_count' => $returns->count(),
        ];
    }

    private function buildOverview(string $period): array
    {
        $now = now(config('store.timezone'));
        $startLocal = match ($period) {
            'today' => $now->copy()->startOfDay(),
            'week' => $now->copy()->startOfWeek(),
            default => $now->copy()->startOfMonth(),
        };
        $orders = $this->counted($startLocal->copy()->utc(), $now->copy()->endOfDay()->utc());
        $sales = $this->netSales($orders, $startLocal->copy()->utc(), $now->copy()->endOfDay()->utc());
        $count = $orders->count();
        $today = $now->toDateString();
        $soon = $now->copy()->addDays(30)->toDateString();

        return [
            'sales_piasters' => $sales,
            'order_count' => $count,
            'average_order_piasters' => $count === 0 ? 0 : intdiv($sales, $count),
            'needs_action' => $this->needsAction(),
            'low_stock' => $this->lowStock(),
            'expiring' => Batch::query()
                ->where('qty_on_hand', '>', 0)
                ->whereDate('expires_on', '>=', $today)
                ->whereDate('expires_on', '<=', $soon)
                ->orderBy('expires_on')
                ->limit(20)
                ->get()
                ->map(fn (Batch $batch) => [
                    'batch_id' => (int) $batch->id,
                    'variant_id' => (int) $batch->product_variant_id,
                    'sku' => (string) $batch->variant?->sku,
                    'expires_on' => $batch->expires_on->toDateString(),
                    'qty_on_hand' => (int) $batch->qty_on_hand,
                ])
                ->all(),
            'top_products' => $this->topProducts($orders->pluck('id')->all()),
        ];
    }

    private function needsAction(): array
    {
        $open = ['confirmed', 'being_prepared', 'out_for_delivery'];
        $orders = Order::query()->whereIn('status', [...$open, 'pending_payment'])->get();
        $rates = ShippingRate::query()->where('is_active', true)->get();
        $late = 0;
        foreach ($orders as $order) {
            if (! in_array($order->status, $open, true) || $order->confirmed_at === null) {
                continue;
            }
            $eta = $this->eta($order, $rates);
            if ($eta !== null && $order->confirmed_at->copy()->addDays($eta)->lt(now())) {
                $late++;
            }
        }

        return [
            'new' => $orders->where('status', 'confirmed')->count(),
            'pending_payment' => $orders->where('status', 'pending_payment')->count(),
            'late' => $late,
        ];
    }

    private function eta(Order $order, $rates): ?int
    {
        $match = $rates->first(function (ShippingRate $rate) use ($order) {
            return (int) $rate->governorate_id === (int) $order->governorate_id
                && $order->area_id !== null
                && (int) $rate->area_id === (int) $order->area_id;
        }) ?? $rates->first(function (ShippingRate $rate) use ($order) {
            return (int) $rate->governorate_id === (int) $order->governorate_id && $rate->area_id === null;
        });

        return $match ? (int) $match->eta_max_days : null;
    }

    private function lowStock(): array
    {
        $rows = [];
        foreach (\App\Modules\Catalog\Models\ProductVariant::query()->where('reorder_qty', '>', 0)->orderBy('id')->get() as $variant) {
            $available = $this->inventory->availableQty((int) $variant->id);
            if ($available >= (int) $variant->reorder_qty) {
                continue;
            }
            $rows[] = [
                'variant_id' => (int) $variant->id,
                'sku' => $variant->sku,
                'available_qty' => $available,
                'reorder_qty' => (int) $variant->reorder_qty,
            ];
            if (count($rows) === 20) {
                break;
            }
        }

        return $rows;
    }

    private function topProducts(array $orderIds): array
    {
        if ($orderIds === []) {
            return [];
        }
        $rows = DB::table('order_lines')
            ->join('product_variants', 'product_variants.id', '=', 'order_lines.product_variant_id')
            ->whereIn('order_lines.order_id', $orderIds)
            ->groupBy('product_variants.product_id')
            ->selectRaw('product_variants.product_id as product_id, SUM(order_lines.qty) as qty, SUM(order_lines.line_total_piasters) as sales')
            ->orderByDesc('qty')
            ->limit(5)
            ->get();
        $products = Product::query()->whereIn('id', $rows->pluck('product_id'))->get()->keyBy('id');

        return $rows->map(function ($row) use ($products) {
            $product = $products->get($row->product_id);

            return [
                'product_id' => (int) $row->product_id,
                'name' => $product ? BilingualData::pair($product->name_ar, $product->name_en) : ['ar' => '', 'en' => ''],
                'qty' => (int) $row->qty,
                'sales_piasters' => (int) $row->sales,
            ];
        })->all();
    }

    private function counted(?Carbon $start, ?Carbon $end)
    {
        $query = Order::query()->whereIn('status', self::COUNTED)->whereNotNull('confirmed_at');
        if ($start && $end) {
            $query->whereBetween('confirmed_at', [$start, $end]);
        }

        return $query->get();
    }

    private function netSales($orders, ?Carbon $start, ?Carbon $end): int
    {
        $sales = (int) $orders->sum(fn (Order $order) => $this->merchandise($order));
        $refunds = Order::query()->where('payment_status', 'refunded');
        if ($start && $end) {
            $refunds->whereBetween('updated_at', [$start, $end]);
        }

        return $sales - (int) $refunds->get()->sum(fn (Order $order) => $this->merchandise($order));
    }

    private function merchandise(Order $order): int
    {
        return (int) $order->merchandise_subtotal_piasters
            - (int) $order->flash_discount_piasters
            - (int) $order->coupon_discount_piasters;
    }

    private function cost(array $orderIds): int
    {
        if ($orderIds === []) {
            return 0;
        }

        return (int) DB::table('order_allocations')
            ->join('order_lines', 'order_lines.id', '=', 'order_allocations.order_line_id')
            ->whereIn('order_lines.order_id', $orderIds)
            ->where('order_allocations.state', 'committed')
            ->selectRaw('COALESCE(SUM(order_allocations.qty * order_allocations.unit_cost_piasters), 0) as cost')
            ->value('cost');
    }

    /**
     * @return array{0: ?Carbon, 1: ?Carbon}
     */
    private function range(?string $from, ?string $to): array
    {
        if ($from === null && $to === null) {
            return [null, null];
        }
        $zone = config('store.timezone');
        $start = Carbon::parse($from ?: $to, $zone)->startOfDay()->utc();
        $end = Carbon::parse($to ?: $from, $zone)->endOfDay()->utc();

        return [$start, $end];
    }
}
