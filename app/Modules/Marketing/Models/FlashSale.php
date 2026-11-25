<?php

namespace App\Modules\Marketing\Models;

use App\Shared\Locale\BilingualData;
use Illuminate\Database\Eloquent\Model;

class FlashSale extends Model
{
    protected $fillable = [
        'name_ar', 'name_en', 'description_ar', 'description_en', 'banner_path',
        'starts_at', 'ends_at', 'allow_coupons', 'status', 'stopped_at',
    ];

    protected function casts(): array
    {
        return [
            'starts_at' => 'datetime',
            'ends_at' => 'datetime',
            'stopped_at' => 'datetime',
            'allow_coupons' => 'boolean',
        ];
    }

    public function items()
    {
        return $this->hasMany(FlashSaleItem::class);
    }

    public function namePair(): array
    {
        return BilingualData::pair($this->name_ar, $this->name_en);
    }
}
