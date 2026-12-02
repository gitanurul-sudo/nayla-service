<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Slice 8: index untuk dashboard & laporan (tanpa cache, jadi query harus murah).
 * - orders(branch_id, created_at): Pesanan Masuk per periode.
 * - order_status_histories(to_status, created_at): Selesai per periode.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('orders', function (Blueprint $table) {
            $table->index(['branch_id', 'created_at']);
        });

        Schema::table('order_status_histories', function (Blueprint $table) {
            $table->index(['to_status', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::table('order_status_histories', function (Blueprint $table) {
            $table->dropIndex(['to_status', 'created_at']);
        });

        Schema::table('orders', function (Blueprint $table) {
            $table->dropIndex(['branch_id', 'created_at']);
        });
    }
};
