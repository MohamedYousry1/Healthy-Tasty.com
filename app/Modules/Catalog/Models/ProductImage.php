<?php

namespace App\Modules\Catalog\Models;

use Illuminate\Database\Eloquent\Model;

class ProductImage extends Model
{
    protected $fillable = ['product_id', 'product_variant_id', 'path', 'alt_ar', 'alt_en', 'sort_order'];
}
