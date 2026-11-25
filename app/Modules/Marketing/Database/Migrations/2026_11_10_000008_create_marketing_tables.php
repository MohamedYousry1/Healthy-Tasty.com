<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('coupons', function (Blueprint $table) {
            $table->id();
            $table->string('code');
            $table->string('code_norm')->unique();
            $table->string('internal_description')->nullable();
            $table->enum('type', ['percent', 'fixed', 'free_shipping']);
            $table->unsignedBigInteger('value_piasters')->nullable();
            $table->unsignedInteger('percent_bp')->nullable();
            $table->unsignedBigInteger('max_discount_piasters')->nullable();
            $table->unsignedBigInteger('min_subtotal_piasters')->default(0);
            $table->timestamp('starts_at');
            $table->timestamp('ends_at');
            $table->unsignedInteger('usage_limit')->nullable();
            $table->unsignedInteger('usage_limit_per_customer')->nullable();
            $table->boolean('combinable_with_flash')->default(false);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('coupon_scopes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('coupon_id')->constrained('coupons')->cascadeOnDelete();
            $table->enum('mode', ['include', 'exclude']);
            $table->enum('scope_type', ['product', 'category', 'brand']);
            $table->unsignedBigInteger('scope_id');
            $table->timestamps();
        });

        Schema::create('coupon_redemptions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('coupon_id')->constrained('coupons')->restrictOnDelete();
            $table->foreignId('order_id')->unique()->constrained('orders')->restrictOnDelete();
            $table->foreignId('customer_id')->nullable()->constrained('customers')->nullOnDelete();
            $table->string('guest_mobile', 11)->nullable();
            $table->unsignedBigInteger('discount_piasters')->default(0);
            $table->enum('status', ['reserved', 'consumed', 'released']);
            $table->timestamps();
        });

        Schema::create('flash_sales', function (Blueprint $table) {
            $table->id();
            $table->string('name_ar');
            $table->string('name_en');
            $table->text('description_ar')->nullable();
            $table->text('description_en')->nullable();
            $table->string('banner_path')->nullable();
            $table->timestamp('starts_at');
            $table->timestamp('ends_at');
            $table->boolean('allow_coupons')->default(true);
            $table->enum('status', ['draft', 'scheduled', 'active', 'ended']);
            $table->timestamp('stopped_at')->nullable();
            $table->timestamps();
        });

        Schema::create('flash_sale_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('flash_sale_id')->constrained('flash_sales')->cascadeOnDelete();
            $table->foreignId('product_variant_id')->constrained('product_variants')->restrictOnDelete();
            $table->enum('discount_type', ['price', 'percent']);
            $table->unsignedBigInteger('sale_price_piasters')->nullable();
            $table->unsignedInteger('percent_bp')->nullable();
            $table->unsignedInteger('qty_allocated');
            $table->unsignedInteger('qty_sold')->default(0);
            $table->unsignedInteger('qty_reserved')->default(0);
            $table->unsignedInteger('max_per_customer')->nullable();
            $table->enum('sold_out_behavior', ['revert_price', 'show_sold_out']);
            $table->timestamps();
            $table->unique(['flash_sale_id', 'product_variant_id']);
        });

        Schema::create('banners', function (Blueprint $table) {
            $table->id();
            $table->string('image_path');
            $table->string('alt_ar');
            $table->string('alt_en');
            $table->string('link_url')->nullable();
            $table->unsignedInteger('sort_order')->default(0);
            $table->timestamp('starts_at')->nullable();
            $table->timestamp('ends_at')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::table('carts', function (Blueprint $table) {
            $table->string('coupon_code')->nullable()->after('customer_id');
        });

        Schema::table('orders', function (Blueprint $table) {
            $table->foreign('coupon_id')->references('id')->on('coupons')->nullOnDelete();
        });

        Schema::table('order_lines', function (Blueprint $table) {
            $table->foreign('flash_sale_item_id')->references('id')->on('flash_sale_items')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('order_lines', function (Blueprint $table) {
            $table->dropForeign(['flash_sale_item_id']);
        });
        Schema::table('orders', function (Blueprint $table) {
            $table->dropForeign(['coupon_id']);
        });
        Schema::table('carts', function (Blueprint $table) {
            $table->dropColumn('coupon_code');
        });
        Schema::dropIfExists('banners');
        Schema::dropIfExists('flash_sale_items');
        Schema::dropIfExists('flash_sales');
        Schema::dropIfExists('coupon_redemptions');
        Schema::dropIfExists('coupon_scopes');
        Schema::dropIfExists('coupons');
    }
};
