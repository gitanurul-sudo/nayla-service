<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Slice 9A — transfer stok antar cabang (OD-06 mekanisme FINAL 2 Des 2026; keputusan 2a, 2 Des 2026).
 *
 * - stock_transfers: data DUA cabang (from_branch_id pengirim, to_branch_id penerima), bukan milik satu
 *   cabang, sehingga tidak memakai BelongsToBranch. Akses selalu dibatasi eksplisit ke cabang staf login
 *   lewat Inventory\Queries\TransferBoard. Status dalam_perjalanan → diterima / dibatalkan.
 *   Satu kirim "Bagi stok" ke banyak tujuan = beberapa baris dengan batch_token sama
 *   (unique per tujuan → klik ganda tidak mencatat dua kali).
 * - stock_transfer_items: ikut induk. unit_cost = snapshot harga modal terakhir pengirim; saat
 *   diterima harga modal terakhir penerima diganti dengan nilai ini. Tiap item merujuk mutasinya.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('stock_transfers', function (Blueprint $table) {
            $table->id();
            $table->foreignId('from_branch_id')->constrained('branches')->restrictOnDelete();
            $table->foreignId('to_branch_id')->constrained('branches')->restrictOnDelete();
            $table->string('status', 20)->default('dalam_perjalanan');
            $table->string('note', 500)->nullable();
            $table->char('batch_token', 36);
            $table->foreignId('sent_by')->constrained('users')->restrictOnDelete();
            $table->foreignId('received_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestamp('received_at')->nullable();
            $table->foreignId('cancelled_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestamp('cancelled_at')->nullable();
            $table->string('cancel_reason', 500)->nullable();
            $table->timestamps();

            $table->unique(['batch_token', 'to_branch_id']);
            $table->index(['from_branch_id', 'status', 'id']);
            $table->index(['to_branch_id', 'status', 'id']);
        });

        Schema::create('stock_transfer_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('stock_transfer_id')->constrained('stock_transfers')->restrictOnDelete();
            $table->foreignId('spare_part_id')->constrained('spare_parts')->restrictOnDelete();
            $table->unsignedInteger('quantity');
            $table->unsignedBigInteger('unit_cost')->nullable();
            $table->foreignId('send_movement_id')->unique()->constrained('stock_movements')->restrictOnDelete();
            $table->foreignId('receive_movement_id')->nullable()->unique()->constrained('stock_movements')->restrictOnDelete();
            $table->foreignId('cancel_movement_id')->nullable()->unique()->constrained('stock_movements')->restrictOnDelete();

            $table->unique(['stock_transfer_id', 'spare_part_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('stock_transfer_items');
        Schema::dropIfExists('stock_transfers');
    }
};
