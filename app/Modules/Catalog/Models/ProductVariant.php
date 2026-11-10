<?php

namespace App\Modules\Catalog\Models;

use App\Shared\Locale\BilingualData;
use Illuminate\Database\Eloquent\Model;

class ProductVariant extends Model
{
    protected $fillable = ['product_id', 'sku', 'name_ar', 'name_en', 'net_weight_grams', 'price_piasters', 'reorder_qty', 'is_active'];

    protected function casts(): array
    {
        return ['is_active' => 'boolean'];
    }

    public function product()
    {
        return $this->belongsTo(Product::class);
    }

    public function namePair(): array
    {
        return BilingualData::pair($this->name_ar, $this->name_en);
    }
}
