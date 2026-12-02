<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Konsultasi dari form publik (FR-PUB-02..06, §16.8; OD-04, OD-19, OD-10(4)).
 * - branch_id dari PublicBranchContext (OD-04 V1: satu cabang aktif).
 * - whatsapp disimpan kanonik +62 (G3).
 * - Foto opsional maks 1, disk privat; path tidak diserialisasi.
 * - Tidak menyimpan IP; tidak otomatis jadi pelanggan/pesanan (FR-PUB-06).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('consultations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('branch_id')->constrained('branches')->restrictOnDelete();
            $table->string('code', 24)->unique();
            $table->string('name', 100);
            $table->string('whatsapp', 20);
            $table->string('device_model', 100);
            $table->text('complaint');
            $table->string('photo_disk', 20)->nullable();
            $table->string('photo_path')->nullable()->unique();
            $table->string('photo_mime', 50)->nullable();
            $table->string('status', 20)->default('belum_dihubungi');
            $table->timestamp('first_contacted_at')->nullable();
            $table->foreignId('first_contacted_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestamps();

            $table->index(['branch_id', 'status', 'created_at']);
            $table->index(['branch_id', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('consultations');
    }
};
