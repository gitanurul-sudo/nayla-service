<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * CR-UJI-31 lanjutan (15 Des 2026): ingatan barang dobel di Excel supplier. Disimpan saat harga
 * disimpan: sheet yang dipakai + harga tiap sheet di file itu. File berikutnya dibandingkan dengan
 * file sebelumnya (bukan dengan katalog), jadi upload ulang file yang sama tidak membalik pilihan.
 * Bentuk: {"pick": "<kunci baris>", "seen": {"<kunci baris>": {"cost_price": 200000, ...}}}.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('spare_parts', function (Blueprint $table) {
            $table->json('price_list_doubles')->nullable()->after('price_list_key');
        });
    }

    public function down(): void
    {
        Schema::table('spare_parts', function (Blueprint $table) {
            $table->dropColumn('price_list_doubles');
        });
    }
};
