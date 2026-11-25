<?php

namespace App\Console\Commands;

use App\Modules\Marketing\Models\FlashSale;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;

class SyncFlashSales extends Command
{
    protected $signature = 'flash-sales:sync-status';

    protected $description = 'Move flash sales between scheduled, active, and ended using the Cairo clock';

    public function handle(): int
    {
        $now = now();
        FlashSale::query()
            ->whereNull('stopped_at')
            ->where('status', 'scheduled')
            ->where('starts_at', '<=', $now)
            ->where('ends_at', '>', $now)
            ->update(['status' => 'active']);
        FlashSale::query()
            ->whereNull('stopped_at')
            ->whereIn('status', ['scheduled', 'active'])
            ->where('ends_at', '<=', $now)
            ->update(['status' => 'ended']);
        Cache::forget('marketing:flash-today');

        return self::SUCCESS;
    }
}
