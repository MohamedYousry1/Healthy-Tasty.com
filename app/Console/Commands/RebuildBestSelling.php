<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

class RebuildBestSelling extends Command
{
    /** signature is the command name that will be used to run the command - php artisan catalog:rebuild-best-selling (or php artisan rebuild-best-selling)
     *  description is the description of the command
     *  self::SUCCESS is the return value of the command
     */
    protected $signature = 'catalog:rebuild-best-selling';

    protected $description = 'Rebuild the best-selling product id list';

    public function handle(): int
    {
        $ids = DB::table('order_lines')
            ->join('orders', 'orders.id', '=', 'order_lines.order_id')
            ->join('product_variants', 'product_variants.id', '=', 'order_lines.product_variant_id')
            ->whereIn('orders.status', ['confirmed', 'being_prepared', 'out_for_delivery', 'delivered'])
            ->groupBy('product_variants.product_id')
            ->orderByRaw('SUM(order_lines.qty) DESC')
            ->pluck('product_variants.product_id')
            ->map(fn ($id) => (int) $id)
            ->all();

        Cache::forever('catalog:best-selling', $ids);

        return self::SUCCESS;
    }
}
