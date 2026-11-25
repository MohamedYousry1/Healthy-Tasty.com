<?php

namespace App\Modules\Orders\Models;

use Illuminate\Database\Eloquent\Model;

class OrderLine extends Model
{
    protected $fillable = [
        'order_id', 'product_variant_id', 'sku', 'product_name_ar', 'product_name_en', 'variant_name_ar', 'variant_name_en',
        'qty', 'unit_base_price_piasters', 'unit_sale_price_piasters', 'flash_discount_piasters', 'coupon_discount_piasters', 'line_total_piasters', 'flash_sale_item_id',
    ];

    public function order()
    {
        return $this->belongsTo(Order::class);
    }

    public function allocations()
    {
        return $this->hasMany(OrderAllocation::class);
    }
}
