<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Foto pesanan di disk privat (D2, G14). Foto awal (is_initial) tidak dihapus/diganti.
 * Tanpa update/delete. Cabang ikut induk.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('order_photos', function (Blueprint $table) {
            $table->id();
            $table->foreignId('order_id')->constrained('orders')->restrictOnDelete();
            $table->string('stage', 20);
            $table->boolean('is_initial')->default(false);
            $table->string('disk', 20);
            $table->string('path', 255)->unique();
            $table->string('mime', 50);
            $table->unsignedInteger('size_bytes');
            $table->foreignId('uploaded_by')->constrained('users')->restrictOnDelete();
            $table->timestamp('created_at')->nullable();

            $table->index(['order_id', 'stage']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('order_photos');
    }
};
