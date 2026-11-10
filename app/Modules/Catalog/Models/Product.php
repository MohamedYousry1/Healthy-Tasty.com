<?php

namespace App\Modules\Catalog\Models;

use App\Shared\Locale\BilingualData;
use Illuminate\Database\Eloquent\Model;

class Product extends Model
{
    protected $fillable = [
        'category_id', 'brand_id', 'status', 'name_ar', 'name_en', 'description_ar', 'description_en',
        'name_ar_norm', 'name_en_norm', 'ingredients_ar', 'ingredients_en', 'ingredients_ar_norm', 'ingredients_en_norm',
        'storage_ar', 'storage_en', 'country_of_origin_ar', 'country_of_origin_en', 'manufacturer_ar', 'manufacturer_en',
        'food_authority_license', 'expiry_display', 'shelf_life_months', 'rating_avg', 'rating_count',
        'meta_title_ar', 'meta_title_en', 'meta_description_ar', 'meta_description_en',
    ];

    public function variants()
    {
        return $this->hasMany(ProductVariant::class);
    }

    public function images()
    {
        return $this->hasMany(ProductImage::class);
    }

    public function brand()
    {
        return $this->belongsTo(Brand::class);
    }

    public function category()
    {
        return $this->belongsTo(Category::class);
    }

    public function allergens()
    {
        return $this->belongsToMany(Allergen::class, 'product_allergen');
    }

    public function dietaryTags()
    {
        return $this->belongsToMany(DietaryTag::class, 'product_dietary_tag');
    }

    public function nutrition()
    {
        return $this->hasOne(NutritionFact::class);
    }

    public function certifications()
    {
        return $this->hasMany(ProductCertification::class);
    }

    public function namePair(): array
    {
        return BilingualData::pair($this->name_ar, $this->name_en);
    }
}
