<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Histori perubahan prioritas (PRIO-1, T5) — append-only. Cabang ikut induk. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('order_priority_changes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('order_id')->constrained('orders')->restrictOnDelete();
            $table->string('from_priority', 20);
            $table->string('to_priority', 20);
            $table->foreignId('changed_by')->constrained('users')->restrictOnDelete();
            $table->timestamp('created_at')->nullable();

            $table->index(['order_id', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('order_priority_changes');
    }
};
