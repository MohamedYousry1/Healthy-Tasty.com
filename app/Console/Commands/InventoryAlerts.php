<?php

namespace App\Console\Commands;

use App\Modules\Inventory\Services\InventoryMaintenance;
use Illuminate\Console\Command;

class InventoryAlerts extends Command
{
    protected $signature = 'inventory:alerts';

    protected $description = 'Store low-stock and expiry notifications, and email admins when SMTP is configured';

    public function handle(InventoryMaintenance $maintenance): int
    {
        $this->info('Alerts: '.$maintenance->raiseAlerts());

        return self::SUCCESS;
    }
}
