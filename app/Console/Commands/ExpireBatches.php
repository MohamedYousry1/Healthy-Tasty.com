<?php

namespace App\Console\Commands;

use App\Modules\Inventory\Services\InventoryMaintenance;
use Illuminate\Console\Command;

class ExpireBatches extends Command
{
    protected $signature = 'inventory:expire-batches';

    protected $description = 'Write an expired movement and zero on-hand quantity for unreserved expired batches';

    public function handle(InventoryMaintenance $maintenance): int
    {
        $this->info('Expired batches: '.$maintenance->expireBatches());

        return self::SUCCESS;
    }
}
