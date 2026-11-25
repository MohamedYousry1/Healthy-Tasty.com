<?php

namespace App\Modules\Marketing\Models;

use App\Modules\Catalog\Models\ProductVariant;
use Illuminate\Database\Eloquent\Model;

class FlashSaleItem extends Model
{
    protected $fillable = [
        'flash_sale_id', 'product_variant_id', 'discount_type', 'sale_price_piasters', 'percent_bp',
        'qty_allocated', 'qty_sold', 'qty_reserved', 'max_per_customer', 'sold_out_behavior',
    ];

    public function sale()
    {
        return $this->belongsTo(FlashSale::class, 'flash_sale_id');
    }

    public function variant()
    {
        return $this->belongsTo(ProductVariant::class, 'product_variant_id');
    }

    public function remaining(): int
    {
        return max(0, (int) $this->qty_allocated - (int) $this->qty_sold - (int) $this->qty_reserved);
    }
}
