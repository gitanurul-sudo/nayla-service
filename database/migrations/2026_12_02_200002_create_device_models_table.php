<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Model HP GLOBAL lintas cabang (OD-07; FR-ADM-INV-07). Mulai kosong (OD-15), diisi Admin.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('device_models', function (Blueprint $table) {
            $table->id();
            $table->string('brand', 50);
            $table->string('name', 100);
            $table->boolean('is_active')->default(true);
            $table->timestamps();

            $table->unique(['brand', 'name']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('device_models');
    }
};
