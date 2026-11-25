<?php

namespace App\Console\Commands;

use App\Modules\Inventory\Services\InventoryGateway;
use App\Modules\Marketing\Services\MarketingGateway;
use App\Modules\Orders\Models\Order;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class ReleaseReservations extends Command
{
    protected $signature = 'reservations:release';

    protected $description = 'Release stock reserved by Paymob orders past the reservation window';

    public function handle(InventoryGateway $inventory, MarketingGateway $marketing): int
    {
        Order::query()
            ->where('status', 'pending_payment')
            ->whereNotNull('reservation_expires_at')
            ->where('reservation_expires_at', '<', now())
            ->orderBy('id')
            ->each(function (Order $order) use ($inventory, $marketing) {
                DB::transaction(function () use ($order, $inventory, $marketing) {
                    $locked = Order::query()->whereKey($order->id)->lockForUpdate()->first();
                    if ($locked === null || $locked->status !== 'pending_payment') {
                        return;
                    }
                    $inventory->release($locked);
                    $marketing->forOrder($locked);
                    $marketing->releasePromotions();
                    $locked->update(['status' => 'payment_failed', 'payment_status' => 'failed']);
                    $locked->payments()->update(['status' => 'failed']);
                });
            });

        return self::SUCCESS;
    }
}
