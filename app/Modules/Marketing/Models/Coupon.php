<?php

namespace App\Modules\Marketing\Models;

use Illuminate\Database\Eloquent\Model;

class Coupon extends Model
{
    protected $fillable = [
        'code', 'code_norm', 'internal_description', 'type', 'value_piasters', 'percent_bp',
        'max_discount_piasters', 'min_subtotal_piasters', 'starts_at', 'ends_at', 'usage_limit',
        'usage_limit_per_customer', 'combinable_with_flash', 'is_active',
    ];

    protected function casts(): array
    {
        return [
            'starts_at' => 'datetime',
            'ends_at' => 'datetime',
            'combinable_with_flash' => 'boolean',
            'is_active' => 'boolean',
        ];
    }

    public function scopes()
    {
        return $this->hasMany(CouponScope::class);
    }

    public function redemptions()
    {
        return $this->hasMany(CouponRedemption::class);
    }
}
