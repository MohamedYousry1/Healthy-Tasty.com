<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('store_settings', function (Blueprint $table) {
            $table->unsignedBigInteger('id')->primary();
            $table->string('store_name_ar')->default('Healthy Testy');
            $table->string('store_name_en')->default('Healthy Testy');
            $table->string('currency', 3)->default('EGP');
            $table->string('phone')->nullable();
            $table->string('email')->nullable();
            $table->string('whatsapp')->nullable();
            $table->unsignedBigInteger('free_shipping_threshold_piasters')->nullable();
            $table->unsignedInteger('reservation_minutes')->default(15);
            $table->unsignedInteger('return_window_hours')->default(48);
            $table->boolean('cod_enabled')->default(true);
            $table->boolean('paymob_enabled')->default(true);
            $table->unsignedInteger('tax_rate_bp')->default(0);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('store_settings');
    }
};
