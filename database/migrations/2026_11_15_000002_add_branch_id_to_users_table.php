<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Migration B — struktur users.branch_id saja (ADR-001 §7.2, OD-35).
 *
 * - Nullable di database (hanya untuk Owner di masa depan); aplikasi tetap
 *   mewajibkan cabang valid untuk Admin dan Teknisi (ADR-001 §7.3 A).
 * - Foreign key ke branches.id dengan ON DELETE RESTRICT, ber-index.
 * - Tidak membaca maupun mengubah data akun. Pengisian ada di Migration C,
 *   karena ALTER TABLE di MySQL melakukan implicit commit.
 */
return new class extends Migration
{
    /** Identitas cabang awal untuk guard rollback (snapshot, sama dengan Migration A). */
    private const CODE = 'NS01';

    /** "Nayla Service – Cabang ITC" dengan tanda pisah en dash (U+2013). */
    private const NAME = "Nayla Service \u{2013} Cabang ITC";

    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->unsignedBigInteger('branch_id')->nullable()->after('is_active')->index();

            $table->foreign('branch_id')
                ->references('id')
                ->on('branches')
                ->restrictOnDelete();
        });
    }

    /**
     * Guard dijalankan SEBELUM kolom dihapus, sehingga rollback individual B
     * tidak pernah menghapus penautan cabang akun bila rollback fondasi tidak aman.
     */
    public function down(): void
    {
        $this->assertSafeToRollBack();

        Schema::table('users', function (Blueprint $table) {
            $table->dropForeign(['branch_id']);
            $table->dropIndex(['branch_id']);
            $table->dropColumn('branch_id');
        });
    }

    /**
     * Guard rollback fondasi cabang — logika identik di Migration A, B, dan C,
     * dijalankan sebelum perubahan apa pun.
     *
     * Rollback hanya boleh bila tabel branches tidak ada/kosong, atau hanya berisi
     * NS01 dengan identitas asli (kode, nama persis, aktif). Cabang tambahan atau
     * NS01 yang identitasnya berubah → rollback ditolak tanpa mengubah database.
     */
    private function assertSafeToRollBack(): void
    {
        if (! Schema::hasTable('branches')) {
            return;
        }

        $branches = DB::table('branches')->orderBy('id')->get(['code', 'name', 'is_active']);

        if ($branches->count() > 1) {
            $this->refuseRollback(sprintf(
                'tabel branches berisi %d cabang (%s); hanya cabang awal %s yang boleh ada',
                $branches->count(),
                $branches->pluck('code')->implode(', '),
                self::CODE,
            ));
        }

        $only = $branches->first();

        if ($only !== null && ($only->code !== self::CODE || $only->name !== self::NAME || (int) $only->is_active !== 1)) {
            $this->refuseRollback(sprintf(
                'identitas cabang %s tidak lagi sesuai ADR-001 (kode/nama persis dan aktif)',
                self::CODE,
            ));
        }
    }

    private function refuseRollback(string $reason): never
    {
        throw new RuntimeException(
            'Rollback add_branch_id_to_users_table dibatalkan: '.$reason.'. '
            .'Tidak ada tabel, kolom, atau data yang diubah.'
        );
    }
};
