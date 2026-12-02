<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Diagnosis bersama (Slice 3A; §6.3, §16.7, DEC-10, G11b, OD-13, OD-23).
 *
 * - diagnoses: SATU per pesanan (UNIQUE order_id), status 6 nilai terpisah dari status pesanan.
 *   lock_version = optimistic lock: Admin & Teknisi menyimpan bersamaan tidak saling timpa.
 * - diagnosis_versions: satu baris draft kerja (is_draft) ditimpa selama draft; versi bernomor
 *   dibuat saat dikirim ke Admin dan setiap Admin mengedit. Versi lama tidak dihapus.
 * - estimated_total: SATU angka final estimasi (Rupiah bulat, OD-13 keputusan pemilik) + durasi teks.
 * - diagnosis_part_needs: kebutuhan sparepart (katalog ATAU manual "belum ada di katalog");
 *   tidak mengurangi stok.
 * Cabang ikut pesanan (orders.branch_id), akses selalu lewat Order ter-scope.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('diagnoses', function (Blueprint $table) {
            $table->id();
            $table->foreignId('order_id')->unique()->constrained('orders')->restrictOnDelete();
            $table->string('status', 30)->default('belum_dimulai');
            $table->unsignedInteger('lock_version')->default(0);
            $table->text('revision_note')->nullable();
            $table->timestamp('started_at')->nullable();
            $table->foreignId('started_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestamp('submitted_at')->nullable();
            $table->timestamp('approved_at')->nullable();
            $table->foreignId('approved_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestamps();

            $table->index('status');
        });

        Schema::create('diagnosis_versions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('diagnosis_id')->constrained('diagnoses')->restrictOnDelete();
            $table->unsignedInteger('version_number')->nullable();
            $table->boolean('is_draft')->default(true);
            $table->string('source', 20);
            $table->text('findings')->nullable();
            $table->text('recommendation')->nullable();
            $table->unsignedBigInteger('estimated_total')->nullable();
            $table->string('estimated_duration', 100)->nullable();
            $table->foreignId('edited_by')->constrained('users')->restrictOnDelete();
            $table->timestamps();

            $table->unique(['diagnosis_id', 'version_number']);
            $table->index(['diagnosis_id', 'is_draft']);
        });

        Schema::create('diagnosis_part_needs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('diagnosis_version_id')->constrained('diagnosis_versions')->cascadeOnDelete();
            $table->foreignId('spare_part_id')->nullable()->constrained('spare_parts')->restrictOnDelete();
            $table->string('manual_name', 150)->nullable();
            $table->unsignedSmallInteger('quantity')->default(1);
            $table->timestamps();

            $table->index('spare_part_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('diagnosis_part_needs');
        Schema::dropIfExists('diagnosis_versions');
        Schema::dropIfExists('diagnoses');
    }
};
