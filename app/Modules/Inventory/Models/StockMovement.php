<?php

namespace App\Modules\Inventory\Models;

use Illuminate\Database\Eloquent\Model;

class StockMovement extends Model
{
    public $timestamps = false;

    protected $fillable = ['batch_id', 'product_variant_id', 'type', 'qty_delta', 'order_id', 'admin_id', 'note', 'created_at'];
}
