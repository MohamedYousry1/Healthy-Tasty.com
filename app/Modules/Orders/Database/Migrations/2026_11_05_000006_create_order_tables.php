<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('idempotency_keys', function (Blueprint $table) {
            $table->id();
            $table->enum('actor_type', ['customer', 'guest']);
            $table->string('actor_key');
            $table->string('idempotency_key');
            $table->char('request_hash', 64);
            $table->unsignedSmallInteger('response_code');
            $table->json('response_body');
            $table->timestamp('created_at')->useCurrent();
            $table->unique(['actor_type', 'actor_key', 'idempotency_key']);
        });

        Schema::create('orders', function (Blueprint $table) {
            $table->id();
            $table->string('number')->unique();
            $table->foreignId('customer_id')->nullable()->constrained('customers')->nullOnDelete();
            $table->string('guest_name')->nullable();
            $table->string('guest_mobile', 11)->nullable();
            $table->string('guest_email')->nullable();
            $table->string('status');
            $table->string('payment_status');
            $table->enum('payment_method', ['cod', 'paymob']);
            $table->foreignId('governorate_id')->constrained('governorates')->restrictOnDelete();
            $table->foreignId('area_id')->nullable()->constrained('areas')->nullOnDelete();
            $table->string('address_line');
            $table->string('building')->nullable();
            $table->string('floor')->nullable();
            $table->string('apartment')->nullable();
            $table->json('address_snapshot');
            $table->unsignedBigInteger('merchandise_subtotal_piasters')->default(0);
            $table->unsignedBigInteger('flash_discount_piasters')->default(0);
            $table->unsignedBigInteger('coupon_discount_piasters')->default(0);
            $table->unsignedBigInteger('coupon_id')->nullable();
            $table->string('coupon_code')->nullable();
            $table->unsignedBigInteger('shipping_fee_piasters')->default(0);
            $table->unsignedBigInteger('total_piasters')->default(0);
            $table->string('tracking_number')->nullable();
            $table->timestamp('reservation_expires_at')->nullable();
            $table->timestamp('confirmed_at')->nullable();
            $table->timestamp('delivered_at')->nullable();
            $table->timestamp('cancelled_at')->nullable();
            $table->boolean('unopened_ack')->default(false);
            $table->timestamps();
        });

        Schema::create('order_lines', function (Blueprint $table) {
            $table->id();
            $table->foreignId('order_id')->constrained('orders')->restrictOnDelete();
            $table->foreignId('product_variant_id')->constrained('product_variants')->restrictOnDelete();
            $table->string('sku');
            $table->string('product_name_ar');
            $table->string('product_name_en');
            $table->string('variant_name_ar');
            $table->string('variant_name_en');
            $table->unsignedInteger('qty');
            $table->unsignedBigInteger('unit_base_price_piasters');
            $table->unsignedBigInteger('unit_sale_price_piasters');
            $table->unsignedBigInteger('flash_discount_piasters')->default(0);
            $table->unsignedBigInteger('coupon_discount_piasters')->default(0);
            $table->unsignedBigInteger('line_total_piasters');
            $table->unsignedBigInteger('flash_sale_item_id')->nullable();
            $table->timestamps();
        });

        Schema::create('order_allocations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('order_line_id')->constrained('order_lines')->restrictOnDelete();
            $table->foreignId('batch_id')->constrained('batches')->restrictOnDelete();
            $table->unsignedInteger('qty');
            $table->unsignedBigInteger('unit_cost_piasters');
            $table->enum('state', ['reserved', 'committed', 'released']);
            $table->timestamps();
        });

        Schema::create('order_status_histories', function (Blueprint $table) {
            $table->id();
            $table->foreignId('order_id')->constrained('orders')->cascadeOnDelete();
            $table->string('from_status')->nullable();
            $table->string('to_status');
            $table->foreignId('admin_id')->nullable()->constrained('admins')->nullOnDelete();
            $table->string('note')->nullable();
            $table->timestamp('created_at')->useCurrent();
        });

        Schema::create('order_notes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('order_id')->constrained('orders')->cascadeOnDelete();
            $table->foreignId('admin_id')->constrained('admins')->restrictOnDelete();
            $table->text('body');
            $table->timestamp('created_at')->useCurrent();
        });

        Schema::create('return_requests', function (Blueprint $table) {
            $table->id();
            $table->foreignId('order_id')->constrained('orders')->restrictOnDelete();
            $table->enum('type', ['cancellation', 'return']);
            $table->string('reason');
            $table->boolean('unopened_ack')->default(false);
            $table->enum('status', ['pending', 'approved', 'rejected'])->default('pending');
            $table->foreignId('admin_id')->nullable()->constrained('admins')->nullOnDelete();
            $table->string('resolution_note')->nullable();
            $table->timestamps();
        });

        Schema::create('payments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('order_id')->constrained('orders')->restrictOnDelete();
            $table->enum('provider', ['paymob', 'cod']);
            $table->string('status');
            $table->unsignedBigInteger('amount_piasters');
            $table->string('paymob_order_id')->nullable()->index();
            $table->string('paymob_transaction_id')->nullable()->unique();
            $table->string('integration_id')->nullable();
            $table->json('raw_callback')->nullable();
            $table->timestamps();
        });

        Schema::table('stock_movements', function (Blueprint $table) {
            $table->foreign('order_id')->references('id')->on('orders')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('stock_movements', function (Blueprint $table) {
            $table->dropForeign(['order_id']);
        });
        Schema::dropIfExists('payments');
        Schema::dropIfExists('return_requests');
        Schema::dropIfExists('order_notes');
        Schema::dropIfExists('order_status_histories');
        Schema::dropIfExists('order_allocations');
        Schema::dropIfExists('order_lines');
        Schema::dropIfExists('orders');
        Schema::dropIfExists('idempotency_keys');
    }
};
