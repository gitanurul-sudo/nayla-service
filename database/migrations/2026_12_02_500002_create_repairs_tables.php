<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Slice 5B — perbaikan & pemakaian sparepart (§14.4.4 DEC-29, §14.4.5, §16.6, §16.9; OD-29;
 * keputusan 2 Des 2026: 4a 5a 6a + 1a 2a 3a 4a).
 *
 * - repairs: status teknis per pesanan (selesai teknis oleh siapa/kapan). Dihapus tanda selesainya
 *   bila Admin mengembalikan ke teknisi. Dasar "Selesai Minggu Ini" teknisi (FR-TEK-DSH-03/08).
 * - repair_logs: jejak append-only (selesai, dikembalikan, kerusakan tambahan, siap diambil).
 * - part_usages: pemakaian sparepart per pesanan; unit_cost = snapshot harga modal saat dipakai.
 *   returned_quantity = cache jumlah yang sudah dikembalikan (dikunci saat pengembalian).
 * - part_returns: pengembalian merujuk pemakaian awal, ke stok tersedia atau rusak (AT-32, 4a).
 * - purchases.order_id: pembelian mendadak untuk satu nota (§16.9, keputusan 3a).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('repairs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('order_id')->unique()->constrained('orders')->restrictOnDelete();
            $table->timestamp('technical_done_at')->nullable();
            $table->foreignId('technical_done_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestamps();

            $table->index(['technical_done_by', 'technical_done_at']);
        });

        Schema::create('repair_logs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('order_id')->constrained('orders')->restrictOnDelete();
            $table->string('type', 30);
            $table->string('note', 1000)->nullable();
            $table->foreignId('created_by')->constrained('users')->restrictOnDelete();
            $table->timestamp('created_at')->nullable();

            $table->index(['order_id', 'id']);
            $table->index(['type', 'order_id']);
        });

        Schema::create('part_usages', function (Blueprint $table) {
            $table->id();
            $table->foreignId('order_id')->constrained('orders')->restrictOnDelete();
            $table->foreignId('spare_part_id')->constrained('spare_parts')->restrictOnDelete();
            $table->unsignedInteger('quantity');
            $table->unsignedInteger('returned_quantity')->default(0);
            $table->unsignedBigInteger('unit_cost')->nullable();
            $table->foreignId('stock_movement_id')->unique()->constrained('stock_movements')->restrictOnDelete();
            $table->char('batch_token', 36);
            $table->foreignId('created_by')->constrained('users')->restrictOnDelete();
            $table->timestamp('created_at')->nullable();

            $table->index(['order_id', 'id']);
            $table->index('batch_token');
        });

        Schema::create('part_returns', function (Blueprint $table) {
            $table->id();
            $table->foreignId('part_usage_id')->constrained('part_usages')->restrictOnDelete();
            $table->unsignedInteger('quantity');
            $table->boolean('to_damaged');
            $table->string('reason', 500);
            $table->foreignId('stock_movement_id')->unique()->constrained('stock_movements')->restrictOnDelete();
            $table->char('submission_token', 36)->unique();
            $table->foreignId('created_by')->constrained('users')->restrictOnDelete();
            $table->timestamp('created_at')->nullable();
        });

        Schema::table('purchases', function (Blueprint $table) {
            $table->foreignId('order_id')->nullable()->after('supplier_id')->constrained('orders')->restrictOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('purchases', function (Blueprint $table) {
            $table->dropConstrainedForeignId('order_id');
        });

        Schema::dropIfExists('part_returns');
        Schema::dropIfExists('part_usages');
        Schema::dropIfExists('repair_logs');
        Schema::dropIfExists('repairs');
    }
};
