<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('categories', function (Blueprint $table) {
            $table->id();
            $table->foreignId('parent_id')->nullable()->constrained('categories')->restrictOnDelete();
            $table->string('name_ar');
            $table->string('name_en');
            $table->string('name_ar_norm');
            $table->string('name_en_norm');
            $table->string('slug')->unique();
            $table->unsignedInteger('sort_order')->default(0);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('brands', function (Blueprint $table) {
            $table->id();
            $table->string('name_ar');
            $table->string('name_en');
            $table->string('name_ar_norm');
            $table->string('name_en_norm');
            $table->string('slug')->unique();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('allergens', function (Blueprint $table) {
            $table->id();
            $table->string('code')->unique();
            $table->string('name_ar');
            $table->string('name_en');
            $table->timestamps();
        });

        Schema::create('dietary_tags', function (Blueprint $table) {
            $table->id();
            $table->string('code')->unique();
            $table->string('name_ar');
            $table->string('name_en');
            $table->timestamps();
        });

        Schema::create('products', function (Blueprint $table) {
            $table->id();
            $table->foreignId('category_id')->constrained('categories')->restrictOnDelete();
            $table->foreignId('brand_id')->constrained('brands')->restrictOnDelete();
            $table->enum('status', ['draft', 'active', 'hidden'])->default('draft');
            $table->string('name_ar');
            $table->string('name_en');
            $table->text('description_ar')->nullable();
            $table->text('description_en')->nullable();
            $table->string('name_ar_norm');
            $table->string('name_en_norm');
            $table->text('ingredients_ar')->nullable();
            $table->text('ingredients_en')->nullable();
            $table->text('ingredients_ar_norm')->nullable();
            $table->text('ingredients_en_norm')->nullable();
            $table->text('storage_ar')->nullable();
            $table->text('storage_en')->nullable();
            $table->string('country_of_origin_ar')->nullable();
            $table->string('country_of_origin_en')->nullable();
            $table->string('manufacturer_ar')->nullable();
            $table->string('manufacturer_en')->nullable();
            $table->string('food_authority_license')->nullable();
            $table->enum('expiry_display', ['nearest_batch', 'shelf_life'])->default('nearest_batch');
            $table->unsignedInteger('shelf_life_months')->nullable(); //the expected shelf life in months.
            $table->decimal('rating_avg', 3, 2)->default(0); //Average rating of the product.
            $table->unsignedInteger('rating_count')->default(0); //Number of ratings for the product.
            $table->string('meta_title_ar')->nullable();
            $table->string('meta_title_en')->nullable();
            $table->string('meta_description_ar')->nullable();
            $table->string('meta_description_en')->nullable();
            $table->timestamps();
        });

        DB::statement('ALTER TABLE products ADD FULLTEXT INDEX products_search (name_ar, name_en, ingredients_ar, ingredients_en) WITH PARSER ngram');

        Schema::create('product_variants', function (Blueprint $table) {
            $table->id();
            $table->foreignId('product_id')->constrained('products')->cascadeOnDelete();
            $table->string('sku')->unique();
            $table->string('name_ar');
            $table->string('name_en');
            $table->unsignedInteger('net_weight_grams')->nullable();
            $table->unsignedBigInteger('price_piasters');
            $table->unsignedInteger('reorder_qty')->default(0);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('product_images', function (Blueprint $table) {
            $table->id();
            $table->foreignId('product_id')->constrained('products')->cascadeOnDelete();
            $table->foreignId('product_variant_id')->nullable()->constrained('product_variants')->nullOnDelete();
            $table->string('path');
            $table->string('alt_ar')->nullable();
            $table->string('alt_en')->nullable();
            $table->unsignedInteger('sort_order')->default(0);
            $table->timestamps();
        });

        Schema::create('nutrition_facts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('product_id')->unique()->constrained('products')->cascadeOnDelete();
            $table->decimal('serving_size', 8, 2);
            $table->string('serving_unit');
            foreach (['per_100', 'per_serving'] as $prefix) {
                foreach (['calories', 'protein', 'carbs', 'sugar', 'fat', 'fiber', 'sodium'] as $nutrient) {
                    $table->decimal($prefix.'_'.$nutrient, 10, 2)->default(0);
                }
            }
            $table->timestamps();
        });

        Schema::create('product_allergen', function (Blueprint $table) {
            $table->foreignId('product_id')->constrained('products')->cascadeOnDelete();
            $table->foreignId('allergen_id')->constrained('allergens')->cascadeOnDelete();
            $table->primary(['product_id', 'allergen_id']);
        });

        Schema::create('product_dietary_tag', function (Blueprint $table) {
            $table->foreignId('product_id')->constrained('products')->cascadeOnDelete();
            $table->foreignId('dietary_tag_id')->constrained('dietary_tags')->cascadeOnDelete();
            $table->primary(['product_id', 'dietary_tag_id']);
        });

        Schema::create('product_certifications', function (Blueprint $table) {
            $table->id();
            $table->foreignId('product_id')->constrained('products')->cascadeOnDelete();
            $table->string('name_ar');
            $table->string('name_en');
            $table->timestamps();
        });

        Schema::create('variant_price_logs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('product_variant_id')->constrained('product_variants')->restrictOnDelete();
            $table->foreignId('admin_id')->nullable()->constrained('admins')->nullOnDelete();
            $table->unsignedBigInteger('old_price_piasters');
            $table->unsignedBigInteger('new_price_piasters');
            $table->timestamp('created_at')->useCurrent();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('variant_price_logs');
        Schema::dropIfExists('product_certifications');
        Schema::dropIfExists('product_dietary_tag');
        Schema::dropIfExists('product_allergen');
        Schema::dropIfExists('nutrition_facts');
        Schema::dropIfExists('product_images');
        Schema::dropIfExists('product_variants');
        Schema::dropIfExists('products');
        Schema::dropIfExists('dietary_tags');
        Schema::dropIfExists('allergens');
        Schema::dropIfExists('brands');
        Schema::dropIfExists('categories');
    }
};
