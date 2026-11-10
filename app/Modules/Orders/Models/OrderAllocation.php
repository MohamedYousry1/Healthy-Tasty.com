<?php

namespace App\Modules\Orders\Models;

use Illuminate\Database\Eloquent\Model;

class OrderAllocation extends Model
{
    protected $fillable = ['order_line_id', 'batch_id', 'qty', 'unit_cost_piasters', 'state'];
}
