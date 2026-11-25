<?php

namespace App\Modules\Cart\Models;

use Illuminate\Database\Eloquent\Model;

class Cart extends Model
{
    protected $fillable = ['token', 'customer_id', 'coupon_code', 'expires_at'];

    protected function casts(): array
    {
        return ['expires_at' => 'datetime'];
    }

    public function items()
    {
        return $this->hasMany(CartItem::class);
    }
}
