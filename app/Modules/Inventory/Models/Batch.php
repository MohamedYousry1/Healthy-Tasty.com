<?php

namespace App\Modules\Inventory\Models;

use App\Modules\Catalog\Models\ProductVariant;
use Illuminate\Database\Eloquent\Model;

class Batch extends Model
{
    protected $fillable = ['product_variant_id', 'lot_code', 'expires_on', 'qty_on_hand', 'qty_reserved', 'unit_cost_piasters'];

    protected function casts(): array
    {
        return ['expires_on' => 'date'];
    }

    public function available(): int
    {
        return max(0, $this->qty_on_hand - $this->qty_reserved);
    }

    public function movements()
    {
        return $this->hasMany(StockMovement::class);
    }

    public function variant()
    {
        return $this->belongsTo(ProductVariant::class, 'product_variant_id');
    }
}
