<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Audit keamanan (TS-3 FINAL, SRS §16.12), milik app/Support.
 *
 * - Mencatat SIAPA (akun + role), AKSI, OBJEK, CABANG, WAKTU — tanpa nilai rahasia,
 *   tanpa IP/perangkat.
 * - branch_id nullable (ADR-001 §7.1): aksi tanpa konteks cabang tetap bisa dicatat.
 * - Append-only; tidak tampil di timeline pesanan.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('audit_logs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('branch_id')->nullable()->constrained('branches')->restrictOnDelete();
            $table->foreignId('user_id')->nullable()->constrained('users')->restrictOnDelete();
            $table->string('user_role', 20)->nullable();
            $table->string('action', 50);
            $table->string('subject_type', 50);
            $table->unsignedBigInteger('subject_id');
            $table->timestamp('created_at')->nullable();

            $table->index(['subject_type', 'subject_id', 'created_at']);
            $table->index(['branch_id', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('audit_logs');
    }
};
