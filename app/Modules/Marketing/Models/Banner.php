<?php

namespace App\Modules\Marketing\Models;

use App\Shared\Locale\BilingualData;
use Illuminate\Database\Eloquent\Model;

class Banner extends Model
{
    protected $fillable = [
        'image_path', 'alt_ar', 'alt_en', 'link_url', 'sort_order', 'starts_at', 'ends_at', 'is_active',
    ];

    protected function casts(): array
    {
        return [
            'starts_at' => 'datetime',
            'ends_at' => 'datetime',
            'is_active' => 'boolean',
        ];
    }

    public function toPublic(): array
    {
        return [
            'id' => $this->id,
            'image_url' => url('storage/'.$this->image_path),
            'alt' => BilingualData::pair($this->alt_ar, $this->alt_en),
            'link_url' => $this->link_url,
            'sort_order' => (int) $this->sort_order,
        ];
    }

    public function toAdmin(): array
    {
        return [
            'id' => $this->id,
            'image_url' => url('storage/'.$this->image_path),
            'alt' => BilingualData::pair($this->alt_ar, $this->alt_en),
            'link_url' => $this->link_url,
            'sort_order' => (int) $this->sort_order,
            'starts_at' => $this->starts_at?->toIso8601String(),
            'ends_at' => $this->ends_at?->toIso8601String(),
            'is_active' => (bool) $this->is_active,
        ];
    }
}
