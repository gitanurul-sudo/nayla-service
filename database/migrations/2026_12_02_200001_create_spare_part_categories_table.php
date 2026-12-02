<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Kategori sparepart GLOBAL lintas cabang (OD-07; §14.4.1 DEC-25). Dinonaktifkan, tidak dihapus.
 * Isi awal daftar umum (OD-15 opsi a); Admin boleh menambah/menonaktifkan.
 */
return new class extends Migration
{
    public const DEFAULTS = ['Baterai', 'LCD/Layar', 'Konektor Cas', 'Kamera', 'Speaker/Mic', 'Tombol', 'Mesin/IC', 'Lainnya'];

    public function up(): void
    {
        Schema::create('spare_part_categories', function (Blueprint $table) {
            $table->id();
            $table->string('name', 100)->unique();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        $now = Carbon::now();
        DB::table('spare_part_categories')->insert(array_map(
            fn (string $name) => ['name' => $name, 'is_active' => true, 'created_at' => $now, 'updated_at' => $now],
            self::DEFAULTS,
        ));
    }

    public function down(): void
    {
        Schema::dropIfExists('spare_part_categories');
    }
};
