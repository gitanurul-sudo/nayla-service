<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Tabel pelanggan — data GLOBAL lintas cabang (keputusan Fase 3.1).
 *
 * - Tanpa branch_id: satu pelanggan satu profil di seluruh jaringan cabang.
 * - phone tidak unique: satu nomor dapat dipakai beberapa anggota keluarga.
 * - Tanpa penghapusan: riwayat servis kelak harus tetap terjaga.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('customers', function (Blueprint $table) {
            $table->id();
            $table->string('name', 100)->index();
            $table->string('phone', 20)->index();
            $table->string('address', 500)->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('customers');
    }
};
