<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Harga katalog (CR-UJI-9, 10 Des 2026). Global untuk semua toko, Rupiah bulat, boleh kosong
 * (belum diisi). Harga toko hanya dipakai cabang yang menjual sparepart lepas (branches.sells_parts).
 * Modal katalog = harga acuan; modal per pembelian tetap di stock_balances.last_cost.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('spare_parts', function (Blueprint $table) {
            $table->unsignedInteger('cost_price')->nullable()->after('min_stock');
            $table->unsignedInteger('shop_price')->nullable()->after('cost_price');
            $table->unsignedInteger('install_price')->nullable()->after('shop_price');
            $table->unsignedInteger('install_price_min')->nullable()->after('install_price');
            $table->timestamp('prices_updated_at')->nullable()->after('install_price_min');
            $table->foreignId('prices_updated_by')->nullable()->after('prices_updated_at')->constrained('users')->nullOnDelete();
        });

        // Riwayat harga append-only: nilai SETELAH perubahan + siapa/kapan (baca: detail sparepart).
        Schema::create('spare_part_price_changes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('spare_part_id')->constrained()->cascadeOnDelete();
            $table->unsignedInteger('cost_price')->nullable();
            $table->unsignedInteger('shop_price')->nullable();
            $table->unsignedInteger('install_price')->nullable();
            $table->unsignedInteger('install_price_min')->nullable();
            $table->string('source', 20)->default('manual');
            $table->foreignId('changed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('created_at')->useCurrent();
            $table->index(['spare_part_id', 'id']);
        });

        Schema::table('branches', function (Blueprint $table) {
            $table->boolean('sells_parts')->default(false)->after('is_active');
        });

        // Saat ini hanya toko ITC (NS01) yang menjual sparepart lepas.
        DB::table('branches')->where('code', 'NS01')->update(['sells_parts' => true]);
    }

    public function down(): void
    {
        Schema::dropIfExists('spare_part_price_changes');
        Schema::table('branches', function (Blueprint $table) {
            $table->dropColumn('sells_parts');
        });
        Schema::table('spare_parts', function (Blueprint $table) {
            $table->dropConstrainedForeignId('prices_updated_by');
            $table->dropColumn(['cost_price', 'shop_price', 'install_price', 'install_price_min', 'prices_updated_at']);
        });
    }
};
