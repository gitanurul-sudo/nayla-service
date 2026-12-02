<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Slice 5A — pembelian, supplier, stok rusak (§14.4.3 DEC-28, §14.4.5, §16.9; OD-16, OD-17).
 *
 * - suppliers: master GLOBAL (dipakai bersama 3 toko seperti katalog), dinonaktifkan bukan dihapus.
 * - purchases / purchase_items: per cabang, append-only. Koreksi = penyesuaian stok beralasan.
 * - stock_balances.damaged: saldo stok rusak terpisah dari tersedia (OD-17); last_cost = harga modal
 *   terkini cabang (= harga pembelian terakhir, DEC-28). Harga modal per cabang karena tiap toko
 *   bisa membeli dengan harga berbeda.
 * - stock_movements: damaged_quantity/damaged_after untuk mutasi stok rusak, unit_cost = snapshot
 *   harga modal (tidak berubah walau pembelian berikutnya beda harga), reference_movement_id untuk
 *   koreksi/pengembalian yang merujuk mutasi awal (AT-32, Slice 5B).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('suppliers', function (Blueprint $table) {
            $table->id();
            $table->string('name', 100)->unique();
            $table->string('phone', 20)->nullable();
            $table->string('address', 255)->nullable();
            $table->string('note', 500)->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('purchases', function (Blueprint $table) {
            $table->id();
            $table->foreignId('branch_id')->constrained('branches')->restrictOnDelete();
            $table->foreignId('supplier_id')->nullable()->constrained('suppliers')->restrictOnDelete();
            $table->string('supplier_invoice', 100)->nullable();
            $table->date('purchased_on');
            $table->unsignedBigInteger('total');
            $table->string('note', 500)->nullable();
            $table->foreignId('created_by')->constrained('users')->restrictOnDelete();
            $table->char('submission_token', 36)->unique();
            $table->timestamp('created_at')->nullable();

            $table->index(['branch_id', 'purchased_on']);
            $table->index(['branch_id', 'supplier_id']);
        });

        Schema::table('stock_balances', function (Blueprint $table) {
            $table->unsignedInteger('damaged')->default(0)->after('available');
            $table->unsignedBigInteger('last_cost')->nullable()->after('damaged');
        });

        Schema::table('stock_movements', function (Blueprint $table) {
            $table->integer('damaged_quantity')->default(0)->after('balance_after');
            $table->unsignedInteger('damaged_after')->default(0)->after('damaged_quantity');
            $table->unsignedBigInteger('unit_cost')->nullable()->after('damaged_after');
            $table->foreignId('reference_movement_id')->nullable()->after('unit_cost')
                ->constrained('stock_movements')->restrictOnDelete();
        });

        Schema::create('purchase_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('purchase_id')->constrained('purchases')->restrictOnDelete();
            $table->foreignId('spare_part_id')->constrained('spare_parts')->restrictOnDelete();
            $table->unsignedInteger('quantity');
            $table->unsignedBigInteger('unit_cost');
            $table->foreignId('stock_movement_id')->unique()->constrained('stock_movements')->restrictOnDelete();

            $table->unique(['purchase_id', 'spare_part_id']);
            $table->index(['spare_part_id', 'purchase_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('purchase_items');

        Schema::table('stock_movements', function (Blueprint $table) {
            $table->dropConstrainedForeignId('reference_movement_id');
            $table->dropColumn(['damaged_quantity', 'damaged_after', 'unit_cost']);
        });

        Schema::table('stock_balances', function (Blueprint $table) {
            $table->dropColumn(['damaged', 'last_cost']);
        });

        Schema::dropIfExists('purchases');
        Schema::dropIfExists('suppliers');
    }
};
