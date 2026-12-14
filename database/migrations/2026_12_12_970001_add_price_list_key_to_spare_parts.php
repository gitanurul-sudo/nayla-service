<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * CR-UJI-31 (12 Des 2026): penghubung baris Excel daftar harga supplier ↔ barang katalog.
 * Nama di katalog sudah dirapikan (beda dengan teks Excel), jadi pencocokan memakai kunci
 * sha1("SHEET|nama barang · kualitas") dari Excel, bukan nama katalog.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('spare_parts', function (Blueprint $table) {
            $table->char('price_list_key', 40)->nullable()->unique()->after('sku');
        });
    }

    public function down(): void
    {
        Schema::table('spare_parts', function (Blueprint $table) {
            $table->dropUnique(['price_list_key']);
            $table->dropColumn('price_list_key');
        });
    }
};
