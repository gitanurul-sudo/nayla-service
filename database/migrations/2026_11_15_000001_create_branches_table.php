<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Migration A — tabel cabang + cabang pertama (ADR-001 §7.2, OD-01, OD-34).
 *
 * - Tabel dibuat hanya bila belum ada: CREATE TABLE di MySQL ter-commit otomatis,
 *   sehingga migration ini aman dijalankan ulang setelah kegagalan sebagian.
 * - Cabang dicari dengan kode, bukan id.
 * - NS01 belum ada        → disisipkan.
 * - NS01 ada dan sesuai   → tidak ada perubahan.
 * - NS01 ada tetapi beda  → gagal; data cabang yang ada tidak pernah ditimpa.
 *
 * Nilai identitas sengaja ditulis di sini (bukan dari kelas aplikasi) agar
 * migration tetap berperilaku sama walaupun kode aplikasi berubah kelak.
 */
return new class extends Migration
{
    private const CODE = 'NS01';

    /** "Nayla Service – Cabang ITC" dengan tanda pisah en dash (U+2013). */
    private const NAME = "Nayla Service \u{2013} Cabang ITC";

    public function up(): void
    {
        if (! Schema::hasTable('branches')) {
            Schema::create('branches', function (Blueprint $table) {
                $table->id();
                $table->string('code', 20)->unique();
                $table->string('name', 100);
                $table->boolean('is_active')->default(true);
                $table->timestamps();
            });
        }

        $existing = DB::table('branches')->where('code', self::CODE)->first();

        if ($existing === null) {
            $now = now();

            DB::table('branches')->insert([
                'code' => self::CODE,
                'name' => self::NAME,
                'is_active' => true,
                'created_at' => $now,
                'updated_at' => $now,
            ]);

            return;
        }

        $this->assertIdentity($existing);
    }

    /**
     * Rollback hanya menghapus tabel bila aman (lihat assertSafeToRollBack()).
     *
     * Foreign key RESTRICT yang masih merujuk branches (mis. users.branch_id bila
     * Migration B belum di-rollback, atau tabel bisnis kelak) membuat MySQL
     * menolak DROP TABLE, sehingga rollback juga gagal dengan aman.
     */
    public function down(): void
    {
        if (! Schema::hasTable('branches')) {
            return;
        }

        $this->assertSafeToRollBack();

        Schema::drop('branches');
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

    /**
     * Membandingkan identitas secara ketat di PHP (byte demi byte), bukan dengan
     * collation MySQL yang tidak peka huruf besar/kecil.
     */
    private function assertIdentity(object $branch): void
    {
        $mismatches = [];

        if ($branch->code !== self::CODE) {
            $mismatches[] = sprintf('kode tersimpan "%s" (diharapkan "%s")', $branch->code, self::CODE);
        }

        if ($branch->name !== self::NAME) {
            $mismatches[] = sprintf('nama tersimpan "%s" (diharapkan "%s")', $branch->name, self::NAME);
        }

        if ((int) $branch->is_active !== 1) {
            $mismatches[] = 'status nonaktif (diharapkan aktif)';
        }

        if ($mismatches !== []) {
            throw new RuntimeException(sprintf(
                'Migration create_branches_table dibatalkan: cabang %s sudah ada dengan identitas berbeda: %s. '
                .'Data cabang tidak diubah. Perbaiki data secara manual setelah disetujui, lalu jalankan ulang.',
                self::CODE,
                implode('; ', $mismatches),
            ));
        }
    }

    private function refuseRollback(string $reason): never
    {
        throw new RuntimeException(
            'Rollback create_branches_table dibatalkan: '.$reason.'. '
            .'Tidak ada tabel, kolom, atau data yang diubah.'
        );
    }
};
