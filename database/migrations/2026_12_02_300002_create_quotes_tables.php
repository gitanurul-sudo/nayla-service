<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Penawaran & keputusan pelanggan (Slice 3B; §16.5, §9.1; keputusan 1a–5a 2 Des 2026).
 *
 * - quotes: versi bernomor per pesanan. Isi diambil dari diagnosis Disetujui; harga boleh diubah
 *   Admin sebelum dikirim. Harga berubah → versi baru, versi lama "diganti" (tidak diedit).
 *   items = salinan sparepart yang terlihat pelanggan saat itu. submission_token anti klik ganda.
 * - quote_decisions: keputusan pelanggan dicatat Admin, satu per penawaran, append-only.
 * Tanpa biaya cek saat ditolak (keputusan 5a, diatur di Slice 6).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('quotes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('order_id')->constrained('orders')->restrictOnDelete();
            $table->foreignId('diagnosis_version_id')->constrained('diagnosis_versions')->restrictOnDelete();
            $table->unsignedInteger('version_number');
            $table->string('status', 20);
            $table->unsignedBigInteger('total');
            $table->string('duration', 100);
            $table->json('items');
            $table->string('note', 500)->nullable();
            $table->foreignId('sent_by')->constrained('users')->restrictOnDelete();
            $table->timestamp('sent_at');
            $table->uuid('submission_token')->unique();
            $table->timestamps();

            $table->unique(['order_id', 'version_number']);
            $table->index(['order_id', 'status']);
        });

        Schema::create('quote_decisions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('quote_id')->unique()->constrained('quotes')->restrictOnDelete();
            $table->string('decision', 10);
            $table->string('note', 500)->nullable();
            $table->foreignId('recorded_by')->constrained('users')->restrictOnDelete();
            $table->timestamp('created_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('quote_decisions');
        Schema::dropIfExists('quotes');
    }
};
