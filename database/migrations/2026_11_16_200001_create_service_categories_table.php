<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Kategori layanan — data GLOBAL lintas cabang, milik modul Orders
 * (keputusan D6/D7/D12, AR-3, T2; SRS §14.4.1, DEC-25).
 *
 * - Tanpa branch_id: satu katalog untuk seluruh cabang.
 * - Nama unik; kategori nonaktif tetap memakai namanya (tidak boleh dibuat ulang).
 * - Tanpa penghapusan fisik dan tanpa soft delete: kategori dinonaktifkan agar
 *   riwayat pesanan lama tetap utuh (§14.4.1).
 * - Katalog boleh kosong; tidak ada seed kategori awal.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('service_categories', function (Blueprint $table) {
            $table->id();
            $table->string('name', 100)->unique();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('service_categories');
    }
};
