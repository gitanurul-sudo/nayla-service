<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Urutan kode konsultasi per cabang per periode YYMM (OD-19: KS-{kode}-YYMM-0001).
 * Dikunci lockForUpdate oleh ConsultationNumberGenerator.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('consultation_number_sequences', function (Blueprint $table) {
            $table->id();
            $table->foreignId('branch_id')->constrained('branches')->restrictOnDelete();
            $table->char('period', 4);
            $table->unsignedInteger('last_number')->default(0);
            $table->timestamps();

            $table->unique(['branch_id', 'period']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('consultation_number_sequences');
    }
};
