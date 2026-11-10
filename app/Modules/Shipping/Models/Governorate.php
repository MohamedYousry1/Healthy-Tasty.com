<?php

namespace App\Modules\Shipping\Models;

use Illuminate\Database\Eloquent\Model;

class Governorate extends Model
{
    protected $fillable = ['code', 'name_ar', 'name_en', 'is_active'];

    protected function casts(): array
    {
        return ['is_active' => 'boolean'];
    }

    public function areas()
    {
        return $this->hasMany(Area::class);
    }
}
