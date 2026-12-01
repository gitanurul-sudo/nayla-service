<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Penugasan teknisi (D5, AR-4). Maksimal satu penugasan aktif per pesanan:
 * kolom generated active_order_id = order_id selama ended_at NULL, lalu UNIQUE.
 * Cabang ikut induk.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('order_assignments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('order_id')->constrained('orders')->restrictOnDelete();
            $table->foreignId('technician_id')->constrained('users')->restrictOnDelete();
            $table->foreignId('assigned_by')->constrained('users')->restrictOnDelete();
            $table->text('note')->nullable();
            $table->timestamp('started_at');
            $table->timestamp('ended_at')->nullable();
            $table->foreignId('ended_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->string('end_reason', 50)->nullable();
            $table->unsignedBigInteger('active_order_id')
                ->nullable()
                ->storedAs('IF(ended_at IS NULL, order_id, NULL)')
                ->unique();
            $table->timestamps();

            $table->index(['technician_id', 'ended_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('order_assignments');
    }
};
