<?php

namespace App\Modules\Catalog\Models;

use Illuminate\Database\Eloquent\Model;

class DietaryTag extends Model
{
    protected $fillable = ['code', 'name_ar', 'name_en'];
}
