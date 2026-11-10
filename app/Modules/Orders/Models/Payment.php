<?php

namespace App\Modules\Orders\Models;

use Illuminate\Database\Eloquent\Model;

class Payment extends Model
{
    protected $fillable = ['order_id', 'provider', 'status', 'amount_piasters', 'paymob_order_id', 'paymob_transaction_id', 'integration_id', 'raw_callback'];

    protected function casts(): array
    {
        return ['raw_callback' => 'array'];
    }

    public function order()
    {
        return $this->belongsTo(Order::class);
    }
}
