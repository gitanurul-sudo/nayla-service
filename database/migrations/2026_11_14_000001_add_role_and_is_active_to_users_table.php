<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Role dan status aktif akun staf (SRS §9.3, §14.2.2, §16.3).
 *
 * - role disimpan sebagai string (bukan ENUM MySQL) agar role baru dapat
 *   ditambahkan tanpa ALTER kolom.
 * - is_active dipakai untuk menonaktifkan akun tanpa menghapus data,
 *   karena akun staf menjadi pelaku pada data transaksi.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->string('role', 20)->after('email')->index();
            $table->boolean('is_active')->default(true)->after('role');
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropIndex(['role']);
            $table->dropColumn(['role', 'is_active']);
        });
    }
};
