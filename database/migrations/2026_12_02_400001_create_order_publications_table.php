<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Tracking pelanggan (Slice 4; FR-PUB-07..09, FR-ADM-STS-06; keputusan 1a–5a 2 Des 2026).
 *
 * - order_publications: update yang DIPUBLIKASIKAN Admin (2a). Pelanggan hanya melihat baris ini,
 *   bukan status internal langsung (FR-PUB-08). Menyimpan status saat dipublikasikan + catatan
 *   publik opsional. Append-only. Cabang ikut pesanan.
 * - branches.address: alamat toko untuk halaman cek status (5a). Diisi lewat
 *   `php artisan nayla:branch-address KODE "alamat"`.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('order_publications', function (Blueprint $table) {
            $table->id();
            $table->foreignId('order_id')->constrained('orders')->restrictOnDelete();
            $table->string('service_status', 30);
            $table->string('public_note', 500)->nullable();
            $table->foreignId('published_by')->constrained('users')->restrictOnDelete();
            $table->timestamp('created_at')->nullable();

            $table->index(['order_id', 'id']);
        });

        Schema::table('branches', function (Blueprint $table) {
            $table->string('address', 255)->nullable()->after('name');
        });
    }

    public function down(): void
    {
        Schema::table('branches', function (Blueprint $table) {
            $table->dropColumn('address');
        });
        Schema::dropIfExists('order_publications');
    }
};
