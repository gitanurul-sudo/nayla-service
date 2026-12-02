<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Katalog sparepart GLOBAL (OD-06 opsi a): satu nama barang dipakai 3 toko, stok terpisah
 * per cabang di stock_balances. Satuan pcs (§16.9). Tanpa harga dulu (keputusan 5a);
 * harga modal menyusul Slice 5 (pembelian). Dinonaktifkan, tidak dihapus (FR-ADM-INV-11).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('spare_parts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('spare_part_category_id')->constrained('spare_part_categories')->restrictOnDelete();
            $table->string('name', 150)->unique();
            $table->string('sku', 50)->nullable()->unique();
            $table->unsignedInteger('min_stock')->default(0);
            $table->boolean('is_active')->default(true);
            $table->timestamps();

            $table->index(['spare_part_category_id', 'is_active']);
        });

        Schema::create('spare_part_device_model', function (Blueprint $table) {
            $table->foreignId('spare_part_id')->constrained('spare_parts')->cascadeOnDelete();
            $table->foreignId('device_model_id')->constrained('device_models')->restrictOnDelete();

            $table->primary(['spare_part_id', 'device_model_id']);
            $table->index('device_model_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('spare_part_device_model');
        Schema::dropIfExists('spare_parts');
    }
};
