<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Slice 12A: kategori "Aksesoris" (antigores dll., dipakai saat servis, keputusan 2a) dan stok minimum
 * default 2 untuk sparepart baru (keputusan 1: satu angka untuk semua cabang).
 */
return new class extends Migration
{
    private const CATEGORY = 'Aksesoris';

    public function up(): void
    {
        if (! DB::table('spare_part_categories')->where('name', self::CATEGORY)->exists()) {
            $now = now();
            DB::table('spare_part_categories')->insert([
                'name' => self::CATEGORY, 'is_active' => true, 'created_at' => $now, 'updated_at' => $now,
            ]);
        }

        Schema::table('spare_parts', function (Blueprint $table) {
            $table->unsignedInteger('min_stock')->default(2)->change();
        });
    }

    public function down(): void
    {
        Schema::table('spare_parts', function (Blueprint $table) {
            $table->unsignedInteger('min_stock')->default(0)->change();
        });

        // Kategori dibiarkan bila sudah dipakai sparepart (restrictOnDelete).
        $id = DB::table('spare_part_categories')->where('name', self::CATEGORY)->value('id');
        if ($id !== null && ! DB::table('spare_parts')->where('spare_part_category_id', $id)->exists()) {
            DB::table('spare_part_categories')->where('id', $id)->delete();
        }
    }
};
