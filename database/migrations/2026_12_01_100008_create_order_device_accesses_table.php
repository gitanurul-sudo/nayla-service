<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Akses perangkat per pesanan (G1, G1a, TS-1, TS-2-B, T5).
 *
 * - method: metode non-rahasia (G1a).
 * - secret: ciphertext saja (kunci DEVICE_SECRET_KEY, bukan APP_KEY); NULL bila
 *   metode tanpa rahasia atau sudah dikosongkan (cleared_at).
 * - Baris tidak dihapus; nilai dikosongkan saat pesanan terminal.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('order_device_accesses', function (Blueprint $table) {
            $table->id();
            $table->foreignId('order_id')->unique()->constrained('orders')->restrictOnDelete();
            $table->string('method', 20);
            $table->text('secret')->nullable();
            $table->foreignId('recorded_by')->constrained('users')->restrictOnDelete();
            $table->timestamp('cleared_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('order_device_accesses');
    }
};
