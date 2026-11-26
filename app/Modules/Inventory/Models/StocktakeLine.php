<?php

namespace App\Modules\Inventory\Models;

use Illuminate\Database\Eloquent\Model;

class StocktakeLine extends Model
{
    protected $fillable = ['stocktake_session_id', 'batch_id', 'counted_qty', 'system_qty'];

    public function batch()
    {
        return $this->belongsTo(Batch::class);
    }
}
