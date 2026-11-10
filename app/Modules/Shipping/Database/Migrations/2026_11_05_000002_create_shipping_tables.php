<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('governorates', function (Blueprint $table) {
            $table->id();
            $table->string('code')->unique();
            $table->string('name_ar');
            $table->string('name_en');
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('areas', function (Blueprint $table) {
            $table->id();
            $table->foreignId('governorate_id')->constrained('governorates')->restrictOnDelete();
            $table->string('name_ar');
            $table->string('name_en');
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('shipping_rates', function (Blueprint $table) {
            $table->id();
            $table->foreignId('governorate_id')->constrained('governorates')->restrictOnDelete();
            $table->foreignId('area_id')->nullable()->constrained('areas')->restrictOnDelete();
            $table->unsignedBigInteger('fee_piasters');
            $table->unsignedSmallInteger('eta_min_days');
            $table->unsignedSmallInteger('eta_max_days');
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        DB::statement('CREATE UNIQUE INDEX shipping_rates_area_unique ON shipping_rates (area_id)');
        DB::statement('CREATE UNIQUE INDEX shipping_rates_governorate_fallback ON shipping_rates ((CASE WHEN area_id IS NULL THEN governorate_id ELSE NULL END))');

        Schema::table('customer_addresses', function (Blueprint $table) {
            $table->foreign('governorate_id')->references('id')->on('governorates')->restrictOnDelete();
            $table->foreign('area_id')->references('id')->on('areas')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('shipping_rates');
        Schema::dropIfExists('areas');
        Schema::dropIfExists('governorates');
    }
};
