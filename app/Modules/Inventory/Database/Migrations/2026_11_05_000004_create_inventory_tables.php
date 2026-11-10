<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('batches', function (Blueprint $table) {
            $table->id();
            $table->foreignId('product_variant_id')->constrained('product_variants')->restrictOnDelete();
            $table->string('lot_code', 64);
            $table->date('expires_on')->index();
            $table->unsignedInteger('qty_on_hand');
            $table->unsignedInteger('qty_reserved')->default(0);
            $table->unsignedBigInteger('unit_cost_piasters');
            $table->timestamps();
            $table->unique(['product_variant_id', 'lot_code']);
        });

        Schema::create('stock_movements', function (Blueprint $table) {
            $table->id();
            $table->foreignId('batch_id')->constrained('batches')->restrictOnDelete();
            $table->foreignId('product_variant_id')->constrained('product_variants')->restrictOnDelete();
            $table->enum('type', ['inbound', 'outbound', 'reserved', 'released', 'damaged', 'expired', 'adjustment']);
            $table->integer('qty_delta');
            $table->foreignId('order_id')->nullable();
            $table->foreignId('admin_id')->nullable()->constrained('admins')->nullOnDelete();
            $table->string('note')->nullable();
            $table->timestamp('created_at')->useCurrent();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('stock_movements');
        Schema::dropIfExists('batches');
    }
};
