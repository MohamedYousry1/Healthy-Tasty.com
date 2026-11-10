<?php

namespace App\Modules\Content\Models;

use Illuminate\Database\Eloquent\Model;

class StoreSetting extends Model
{
    protected $primaryKey = 'id';

    public $incrementing = false;

    protected $fillable = [
        'id', 'store_name_ar', 'store_name_en', 'currency', 'phone', 'email', 'whatsapp',
        'free_shipping_threshold_piasters', 'reservation_minutes', 'return_window_hours',
        'cod_enabled', 'paymob_enabled', 'tax_rate_bp',
    ];

    protected function casts(): array
    {
        return ['cod_enabled' => 'boolean', 'paymob_enabled' => 'boolean'];
    }

    public static function current(): self
    {
        return self::query()->findOrFail(1);
    }
}
