<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Kebutuhan awal tidak lagi diisi di form (cukup Keluhan). Kolom dipertahankan
 * agar pesanan lama tetap menampilkan isinya.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('orders', function (Blueprint $table) {
            $table->text('initial_need')->nullable()->change();
        });
    }

    public function down(): void
    {
        Schema::table('orders', function (Blueprint $table) {
            $table->text('initial_need')->nullable(false)->change();
        });
    }
};
