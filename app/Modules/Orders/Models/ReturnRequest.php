<?php

namespace App\Modules\Orders\Models;

use Illuminate\Database\Eloquent\Model;

class ReturnRequest extends Model
{
    protected $fillable = ['order_id', 'type', 'reason', 'unopened_ack', 'status', 'admin_id', 'resolution_note'];

    protected function casts(): array
    {
        return ['unopened_ack' => 'boolean'];
    }

    public function order()
    {
        return $this->belongsTo(Order::class);
    }
}
