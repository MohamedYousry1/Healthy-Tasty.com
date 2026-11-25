<?php

namespace App\Modules\Marketing\Models;

use Illuminate\Database\Eloquent\Model;

class CouponScope extends Model
{
    protected $fillable = ['coupon_id', 'mode', 'scope_type', 'scope_id'];
}
