<?php

namespace App\Modules\Shipping\Models;

use Illuminate\Database\Eloquent\Model;

class ShippingRate extends Model
{
    protected $fillable = ['governorate_id', 'area_id', 'fee_piasters', 'eta_min_days', 'eta_max_days', 'is_active'];

    protected function casts(): array
    {
        return ['is_active' => 'boolean'];
    }
}
