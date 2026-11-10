<?php

namespace App\Modules\Orders\Models;

use App\Modules\Identity\Models\Customer;
use Illuminate\Database\Eloquent\Model;

class Order extends Model
{
    protected $fillable = [
        'number', 'customer_id', 'guest_name', 'guest_mobile', 'guest_email', 'status', 'payment_status', 'payment_method',
        'governorate_id', 'area_id', 'address_line', 'building', 'floor', 'apartment', 'address_snapshot',
        'merchandise_subtotal_piasters', 'flash_discount_piasters', 'coupon_discount_piasters', 'coupon_id', 'coupon_code',
        'shipping_fee_piasters', 'total_piasters', 'tracking_number', 'reservation_expires_at', 'confirmed_at', 'delivered_at', 'cancelled_at', 'unopened_ack',
    ];

    protected function casts(): array
    {
        return [
            'address_snapshot' => 'array',
            'reservation_expires_at' => 'datetime',
            'confirmed_at' => 'datetime',
            'delivered_at' => 'datetime',
            'cancelled_at' => 'datetime',
            'unopened_ack' => 'boolean',
        ];
    }

    public function customer()
    {
        return $this->belongsTo(Customer::class);
    }

    public function lines()
    {
        return $this->hasMany(OrderLine::class);
    }

    public function payments()
    {
        return $this->hasMany(Payment::class);
    }
}
