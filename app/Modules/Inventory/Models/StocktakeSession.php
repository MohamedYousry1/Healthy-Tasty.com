<?php

namespace App\Modules\Inventory\Models;

use Illuminate\Database\Eloquent\Model;

class StocktakeSession extends Model
{
    protected $fillable = ['status', 'admin_id', 'posted_at'];

    protected function casts(): array
    {
        return ['posted_at' => 'datetime'];
    }

    public function lines()
    {
        return $this->hasMany(StocktakeLine::class);
    }
}
