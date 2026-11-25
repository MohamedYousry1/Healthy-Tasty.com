<?php

namespace App\Modules\Marketing\Models;

use App\Modules\Orders\Models\Order;
use Illuminate\Database\Eloquent\Model;

class CouponRedemption extends Model
{
    protected $fillable = [
        'coupon_id', 'order_id', 'customer_id', 'guest_mobile', 'discount_piasters', 'status',
    ];

    public function coupon()
    {
        return $this->belongsTo(Coupon::class);
    }

    public function order()
    {
        return $this->belongsTo(Order::class);
    }
}
