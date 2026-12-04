<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Slice 13A:
 * - keputusan 1a: kolom Merek/Kualitas (`variant`). Tiap varian = sparepart sendiri; `name` tetap nama
 *   lengkap unik yang tampil di mana-mana ("LCD iPhone 11 · GX Incell"), dirakit dari nama barang + varian.
 * - keputusan 5a: kategori "Tombol" dipecah jadi "Tombol Luar" (kategori lama diganti nama, sparepart
 *   yang sudah ada ikut) + "Tombol Dalam" (baru).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('spare_parts', function (Blueprint $table) {
            $table->string('variant', 80)->nullable()->after('name');
            $table->index('variant');
        });

        $now = now();
        DB::table('spare_part_categories')->where('name', 'Tombol')->update(['name' => 'Tombol Luar', 'updated_at' => $now]);
        if (! DB::table('spare_part_categories')->where('name', 'Tombol Dalam')->exists()) {
            DB::table('spare_part_categories')->insert([
                'name' => 'Tombol Dalam', 'is_active' => true, 'created_at' => $now, 'updated_at' => $now,
                // Garansi default sama dengan Tombol Luar (kategori asal).
                'warranty_days' => (int) DB::table('spare_part_categories')->where('name', 'Tombol Luar')->value('warranty_days'),
            ]);
        }
    }

    public function down(): void
    {
        $inner = DB::table('spare_part_categories')->where('name', 'Tombol Dalam')->value('id');
        if ($inner !== null && ! DB::table('spare_parts')->where('spare_part_category_id', $inner)->exists()) {
            DB::table('spare_part_categories')->where('id', $inner)->delete();
        }
        if (! DB::table('spare_part_categories')->where('name', 'Tombol')->exists()) {
            DB::table('spare_part_categories')->where('name', 'Tombol Luar')->update(['name' => 'Tombol']);
        }

        Schema::table('spare_parts', function (Blueprint $table) {
            $table->dropIndex(['variant']);
            $table->dropColumn('variant');
        });
    }
};
