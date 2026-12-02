<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Slice 7B — garansi & klaim (§14.3.1–§14.3.5, §16.11; AT-25; OD-09, OD-18; keputusan 3a 4a 5a).
 *
 * - spare_part_categories.warranty_days: masa garansi default per kategori (LCD 7 hari, DEC-22).
 * - warranty_items: masa garansi TERSIMPAN per item saat serah terima (sparepart / jasa), sehingga
 *   ubah default kategori tidak mengubah garansi lama. Berlaku s/d ends_on (tanggal WIB).
 * - orders.warranty_of_order_id: pesanan klaim tertaut nota asal.
 * - warranty_claims: item yang diklaim per pesanan klaim, "klaim ke-N", alasan pengecualian bila N>1,
 *   keputusan Admin (valid → gratis; tidak valid → servis berbayar/batal).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('spare_part_categories', function (Blueprint $table) {
            $table->unsignedSmallInteger('warranty_days')->default(0)->after('name');
        });
        DB::table('spare_part_categories')->where('name', 'LCD/Layar')->update(['warranty_days' => 7]);

        Schema::table('orders', function (Blueprint $table) {
            $table->foreignId('warranty_of_order_id')->nullable()->after('customer_id')
                ->constrained('orders')->restrictOnDelete();
        });

        Schema::create('warranty_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('branch_id')->constrained('branches')->restrictOnDelete();
            $table->foreignId('order_id')->constrained('orders')->restrictOnDelete();
            $table->string('kind', 20);
            $table->foreignId('spare_part_id')->nullable()->constrained('spare_parts')->restrictOnDelete();
            $table->string('label', 150);
            $table->unsignedSmallInteger('quantity')->default(1);
            $table->unsignedSmallInteger('days');
            $table->date('starts_on');
            $table->date('ends_on');
            $table->timestamp('created_at')->nullable();

            $table->index(['branch_id', 'order_id']);
        });

        Schema::create('warranty_claims', function (Blueprint $table) {
            $table->id();
            $table->foreignId('branch_id')->constrained('branches')->restrictOnDelete();
            $table->foreignId('claim_order_id')->constrained('orders')->restrictOnDelete();
            $table->foreignId('warranty_item_id')->constrained('warranty_items')->restrictOnDelete();
            $table->unsignedSmallInteger('claim_number');
            $table->string('exception_reason', 500)->nullable();
            $table->string('decision', 20)->default('menunggu');
            $table->string('decision_note', 500)->nullable();
            $table->foreignId('decided_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestamp('decided_at')->nullable();
            $table->foreignId('created_by')->constrained('users')->restrictOnDelete();
            $table->timestamps();

            $table->unique(['claim_order_id', 'warranty_item_id']);
            $table->index(['warranty_item_id', 'decision']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('warranty_claims');
        Schema::dropIfExists('warranty_items');

        Schema::table('orders', function (Blueprint $table) {
            $table->dropConstrainedForeignId('warranty_of_order_id');
        });

        Schema::table('spare_part_categories', function (Blueprint $table) {
            $table->dropColumn('warranty_days');
        });
    }
};
