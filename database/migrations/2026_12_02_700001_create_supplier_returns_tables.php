<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Slice 7A — retur ke supplier (§16.9; §16.16 #13; keputusan 1b 2a, 2 Des 2026).
 *
 * - supplier_returns: satu kiriman retur (1 sparepart, N pcs) dari stok rusak ATAU stok tersedia.
 *   Saat dikirim, barang keluar dari saldo asal → terpisah dari stok tersedia (§16.9).
 * - supplier_return_outcomes: jawaban supplier, boleh dipecah per jumlah: tukar (stok tersedia
 *   bertambah), potong nota / uang kembali (nominal dicatat), ditolak (kembali ke saldo asal).
 * Keduanya per cabang & append-only.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('supplier_returns', function (Blueprint $table) {
            $table->id();
            $table->foreignId('branch_id')->constrained('branches')->restrictOnDelete();
            $table->foreignId('supplier_id')->constrained('suppliers')->restrictOnDelete();
            $table->foreignId('spare_part_id')->constrained('spare_parts')->restrictOnDelete();
            $table->string('source', 20);
            $table->unsignedInteger('quantity');
            $table->string('reason', 500);
            $table->date('sent_on');
            $table->foreignId('stock_movement_id')->unique()->constrained('stock_movements')->restrictOnDelete();
            $table->foreignId('created_by')->constrained('users')->restrictOnDelete();
            $table->char('submission_token', 36)->unique();
            $table->timestamp('created_at')->nullable();

            $table->index(['branch_id', 'sent_on']);
            $table->index(['branch_id', 'supplier_id']);
        });

        Schema::create('supplier_return_outcomes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('branch_id')->constrained('branches')->restrictOnDelete();
            $table->foreignId('supplier_return_id')->constrained('supplier_returns')->restrictOnDelete();
            $table->string('result', 20);
            $table->unsignedInteger('quantity');
            $table->unsignedBigInteger('amount')->nullable();
            $table->string('note', 500)->nullable();
            $table->date('resolved_on');
            $table->foreignId('stock_movement_id')->nullable()->unique()->constrained('stock_movements')->restrictOnDelete();
            $table->foreignId('created_by')->constrained('users')->restrictOnDelete();
            $table->char('submission_token', 36)->unique();
            $table->timestamp('created_at')->nullable();

            $table->index(['branch_id', 'supplier_return_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('supplier_return_outcomes');
        Schema::dropIfExists('supplier_returns');
    }
};
