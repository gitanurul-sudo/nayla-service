<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Riwayat upaya kontak WhatsApp (OD-19, CONSULT-01). Append-only; setiap klik
 * "Hubungi via WhatsApp" = satu baris. Cabang ikut induk.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('consultation_contact_attempts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('consultation_id')->constrained('consultations')->restrictOnDelete();
            $table->foreignId('contacted_by')->constrained('users')->restrictOnDelete();
            $table->timestamp('created_at')->nullable();

            $table->index(['consultation_id', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('consultation_contact_attempts');
    }
};
