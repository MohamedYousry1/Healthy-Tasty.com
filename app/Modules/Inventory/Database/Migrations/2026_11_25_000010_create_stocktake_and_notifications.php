<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('stocktake_sessions', function (Blueprint $table) {
            $table->id();
            $table->enum('status', ['open', 'posted'])->default('open');
            $table->foreignId('admin_id')->constrained('admins')->restrictOnDelete();
            $table->timestamp('posted_at')->nullable();
            $table->timestamps();
        });

        Schema::create('stocktake_lines', function (Blueprint $table) {
            $table->id();
            $table->foreignId('stocktake_session_id')->constrained('stocktake_sessions')->cascadeOnDelete();
            $table->foreignId('batch_id')->constrained('batches')->restrictOnDelete();
            $table->unsignedInteger('counted_qty');
            $table->unsignedInteger('system_qty');
            $table->timestamps();
            $table->unique(['stocktake_session_id', 'batch_id']);
        });

        Schema::create('admin_notifications', function (Blueprint $table) {
            $table->id();
            $table->enum('type', ['low_stock', 'expiry_30', 'expiry_60', 'expiry_90']);
            $table->string('subject_type', 32);
            $table->unsignedBigInteger('subject_id');
            $table->date('alert_on');
            $table->string('title');
            $table->text('body');
            $table->timestamp('read_at')->nullable();
            $table->timestamps();
            $table->unique(['type', 'subject_type', 'subject_id', 'alert_on'], 'admin_notifications_dedupe');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('admin_notifications');
        Schema::dropIfExists('stocktake_lines');
        Schema::dropIfExists('stocktake_sessions');
    }
};
