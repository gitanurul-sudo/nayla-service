<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Slice 6 — pembayaran, serah terima, pembatalan saat perbaikan (§9.2, §14.3.6, §16.10, §16.12;
 * FR-ADM-STS-09..12, FR-PUB-12; keputusan 1a 2a 3a 4a 5a, 2 Des 2026).
 *
 * - payments: ledger per cabang, append-only. type pembayaran/refund (refund transaksi terpisah,
 *   DEC-24); paid_at = waktu uang diterima/dikembalikan (dasar laporan kas, AT-14/AT-38).
 *   Nominal rupiah bulat (konsisten dengan quotes.total).
 * - device_handovers: satu per pesanan. diambil (setelah lunas → Selesai otomatis) atau
 *   dikembalikan (pesanan batal, FR-PUB-12/AT-12).
 * - orders.cancellation_fee: biaya yang tetap ditagih saat batal setelah perbaikan dimulai (4a);
 *   diisi Admin, tanpa rumus otomatis (§16.10).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('payments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('branch_id')->constrained('branches')->restrictOnDelete();
            $table->foreignId('order_id')->constrained('orders')->restrictOnDelete();
            $table->string('type', 20);
            $table->string('method', 20);
            $table->unsignedBigInteger('amount');
            $table->dateTime('paid_at');
            $table->string('note', 500)->nullable();
            $table->foreignId('recorded_by')->constrained('users')->restrictOnDelete();
            $table->char('submission_token', 36)->unique();
            $table->timestamp('created_at')->nullable();

            $table->index(['order_id', 'id']);
            $table->index(['branch_id', 'paid_at']);
        });

        Schema::create('device_handovers', function (Blueprint $table) {
            $table->id();
            $table->foreignId('order_id')->unique()->constrained('orders')->restrictOnDelete();
            $table->string('kind', 20);
            $table->string('receiver_name', 100);
            $table->string('condition_note', 1000)->nullable();
            $table->dateTime('handed_at');
            $table->foreignId('handed_by')->constrained('users')->restrictOnDelete();
            $table->timestamp('created_at')->nullable();
        });

        Schema::table('orders', function (Blueprint $table) {
            $table->unsignedBigInteger('cancellation_fee')->nullable()->after('service_status');
        });
    }

    public function down(): void
    {
        Schema::table('orders', function (Blueprint $table) {
            $table->dropColumn('cancellation_fee');
        });

        Schema::dropIfExists('device_handovers');
        Schema::dropIfExists('payments');
    }
};
