<?php

namespace App\Modules\Catalog\Models;

use App\Shared\Locale\ArabicNormalizer;
use App\Shared\Locale\BilingualData;
use Illuminate\Database\Eloquent\Model;

class Category extends Model
{
    protected $fillable = ['parent_id', 'name_ar', 'name_en', 'name_ar_norm', 'name_en_norm', 'slug', 'sort_order', 'is_active'];

    protected function casts(): array
    {
        return ['is_active' => 'boolean'];
    }

    public function children()
    {
        return $this->hasMany(self::class, 'parent_id');
    }

    public static function store(array $input): self
    {
        $name = BilingualData::requireBoth($input['name'] ?? null, 'name');
        if (! empty($input['parent_id'])) {
            $parent = self::query()->findOrFail($input['parent_id']);
            if ($parent->parent_id !== null) {
                throw new \App\Shared\Http\BusinessException('validation_error', [
                    'ar' => 'التصنيف لا يتجاوز مستويين',
                    'en' => 'Categories are limited to two levels',
                ], 422, 'parent_id');
            }
        }

        return self::query()->create([
            'parent_id' => $input['parent_id'] ?? null,
            'name_ar' => $name['ar'],
            'name_en' => $name['en'],
            'name_ar_norm' => ArabicNormalizer::normalize($name['ar']),
            'name_en_norm' => ArabicNormalizer::normalize($name['en']),
            'slug' => $input['slug'],
            'sort_order' => $input['sort_order'] ?? 0,
            'is_active' => $input['is_active'] ?? true,
        ]);
    }

    public function toCard(): array
    {
        return [
            'id' => $this->id,
            'name' => BilingualData::pair($this->name_ar, $this->name_en),
            'slug' => $this->slug,
            'sort_order' => $this->sort_order,
            'children' => [],
        ];
    }
}
