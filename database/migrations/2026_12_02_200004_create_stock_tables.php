<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Stok per cabang (OD-06 FINAL; §14.4.6 DEC-31; OD-17 bagian awal).
 * - stock_movements: ledger append-only, tidak dihapus. quantity bertanda (+ masuk, - keluar).
 * - stock_balances: saldo tersedia per cabang per sparepart, dikunci saat mutasi; tidak boleh minus.
 *   Kolom stok rusak/retur menyusul Slice 5/7 (OD-17).
 * - submission_token UNIQUE mencegah mutasi ganda karena klik dua kali.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('stock_balances', function (Blueprint $table) {
            $table->id();
            $table->foreignId('branch_id')->constrained('branches')->restrictOnDelete();
            $table->foreignId('spare_part_id')->constrained('spare_parts')->restrictOnDelete();
            $table->unsignedInteger('available')->default(0);
            $table->timestamps();

            $table->unique(['branch_id', 'spare_part_id']);
            $table->index(['spare_part_id', 'branch_id']);
        });

        Schema::create('stock_movements', function (Blueprint $table) {
            $table->id();
            $table->foreignId('branch_id')->constrained('branches')->restrictOnDelete();
            $table->foreignId('spare_part_id')->constrained('spare_parts')->restrictOnDelete();
            $table->string('type', 30);
            $table->integer('quantity');
            $table->unsignedInteger('balance_after');
            $table->string('reason', 500)->nullable();
            $table->foreignId('created_by')->constrained('users')->restrictOnDelete();
            $table->char('submission_token', 36)->unique();
            $table->timestamp('created_at')->nullable();

            $table->index(['branch_id', 'spare_part_id', 'created_at']);
            $table->index(['branch_id', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('stock_movements');
        Schema::dropIfExists('stock_balances');
    }
};
