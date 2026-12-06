<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Slice 12C — Tutup Toko & laporan harian.
 *
 * store_closings: satu baris per tutup toko per cabang per tanggal (WIB). Tutup ulang = versi baru
 * (versi lama tetap, keputusan 4a). status: ditutup | tidak_ditutup (dibuat otomatis 23:00 WIB, 5a).
 * Kas (keputusan 2b): drawer_total (uang di laci) − opening_float (modal kembalian) dibanding
 * expected_cash (tunai bayar − refund tunai) → difference. summary = snapshot angka laporan saat tutup.
 *
 * notifications: tabel standar Laravel (database channel) untuk lonceng Owner (6a).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('store_closings', function (Blueprint $table) {
            $table->id();
            $table->foreignId('branch_id')->constrained('branches')->restrictOnDelete();
            $table->date('business_date');
            $table->unsignedSmallInteger('version');
            $table->string('status', 20);
            $table->unsignedBigInteger('drawer_total')->nullable();
            $table->unsignedBigInteger('opening_float')->nullable();
            $table->bigInteger('expected_cash');
            $table->bigInteger('difference')->nullable();
            $table->string('note', 500)->nullable();
            $table->string('reason', 500)->nullable();
            $table->json('summary');
            $table->foreignId('closed_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestamp('closed_at');
            $table->timestamps();

            $table->unique(['branch_id', 'business_date', 'version']);
            $table->index('business_date');
        });

        Schema::create('notifications', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('type');
            $table->morphs('notifiable');
            $table->text('data');
            $table->timestamp('read_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('notifications');
        Schema::dropIfExists('store_closings');
    }
};
