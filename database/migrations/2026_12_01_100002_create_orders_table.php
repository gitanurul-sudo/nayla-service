<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Pesanan servis — data ber-cabang (ADR-001 §7.1), milik Orders (spec 3.2 §3).
 *
 * - Data penerimaan terkunci setelah disimpan (G12); koreksi lewat order_corrections.
 * - Prioritas di pesanan, bukan penugasan (D13/PRIO-1).
 * - Kelengkapan & kondisi fisik wajib (G6); nama kontak alternatif opsional (G8).
 * - Tanpa hapus fisik (§9.1); FK RESTRICT.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('orders', function (Blueprint $table) {
            $table->id();
            $table->foreignId('branch_id')->constrained('branches')->restrictOnDelete();
            $table->string('order_number', 20)->unique();
            $table->foreignId('customer_id')->constrained('customers')->restrictOnDelete();
            $table->foreignId('service_category_id')->nullable()->constrained('service_categories')->restrictOnDelete();
            $table->text('initial_need');
            $table->string('device_brand', 100);
            $table->string('device_model', 100);
            $table->text('complaint');
            $table->text('accessories');
            $table->text('physical_condition');
            $table->string('service_mode', 20)->nullable();
            $table->string('priority', 20)->default('normal');
            $table->string('alt_phone', 20)->nullable();
            $table->string('alt_contact_name', 100)->nullable();
            $table->string('service_status', 30)->default('baru_dicatat');
            $table->char('submission_token', 36)->unique();
            $table->foreignId('received_by')->constrained('users')->restrictOnDelete();
            $table->timestamps();

            $table->index(['branch_id', 'service_status']);
            $table->index(['branch_id', 'priority', 'created_at']);
            $table->index(['customer_id', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('orders');
    }
};
