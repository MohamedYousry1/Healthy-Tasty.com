<?php

namespace App\Modules\Catalog\Models;

use Illuminate\Database\Eloquent\Model;

class ProductCertification extends Model
{
    protected $fillable = ['product_id', 'name_ar', 'name_en'];
}
