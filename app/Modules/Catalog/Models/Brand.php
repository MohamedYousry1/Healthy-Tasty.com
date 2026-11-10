<?php

namespace App\Modules\Catalog\Models;

use App\Shared\Locale\ArabicNormalizer;
use App\Shared\Locale\BilingualData;
use Illuminate\Database\Eloquent\Model;

class Brand extends Model
{
    protected $fillable = ['name_ar', 'name_en', 'name_ar_norm', 'name_en_norm', 'slug', 'is_active'];

    protected function casts(): array
    {
        return ['is_active' => 'boolean'];
    }

    public static function store(array $input): self
    {
        $name = BilingualData::requireBoth($input['name'] ?? null, 'name');

        return self::query()->create([
            'name_ar' => $name['ar'],
            'name_en' => $name['en'],
            'name_ar_norm' => ArabicNormalizer::normalize($name['ar']),
            'name_en_norm' => ArabicNormalizer::normalize($name['en']),
            'slug' => $input['slug'],
            'is_active' => $input['is_active'] ?? true,
        ]);
    }
}
