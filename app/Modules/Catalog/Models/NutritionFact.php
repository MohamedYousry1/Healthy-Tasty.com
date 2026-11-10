<?php

namespace App\Modules\Catalog\Models;

use Illuminate\Database\Eloquent\Model;

class NutritionFact extends Model
{
    protected $fillable = [
        'product_id', 'serving_size', 'serving_unit',
        'per_100_calories', 'per_100_protein', 'per_100_carbs', 'per_100_sugar', 'per_100_fat', 'per_100_fiber', 'per_100_sodium',
        'per_serving_calories', 'per_serving_protein', 'per_serving_carbs', 'per_serving_sugar', 'per_serving_fat', 'per_serving_fiber', 'per_serving_sodium',
    ];
}
