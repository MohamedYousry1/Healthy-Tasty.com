<?php

namespace App\Modules\Catalog\Jobs;

use App\Modules\Catalog\Services\CatalogReader;
use App\Modules\Catalog\Services\ProductWriter;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Cache;

class ImportProducts implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public function __construct(public array $rows)
    {
        $this->afterCommit = false;
    }

    public function handle(ProductWriter $writer, CatalogReader $catalog): void
    {
        $ids = [];
        foreach ($this->rows as $row) {
            $ids[] = $writer->import($row)->id;
        }
        if ($ids === []) {
            return;
        }
        $catalog->bump();
        foreach ($ids as $id) {
            Cache::forget('catalog:product:'.$id);
        }
    }
}
