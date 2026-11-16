<?php

namespace Tests\Feature\Support\Branch;

use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use PHPUnit\Framework\Attributes\DataProvider;
use RuntimeException;
use Tests\Feature\Support\Branch\Concerns\BranchMigrationHelpers;
use Tests\TestCase;
use Throwable;

/**
 * Keamanan rollback fondasi cabang — Migration A, B, C (ADR-001 §7.2).
 *
 * Rollback hanya boleh bila tabel branches kosong atau hanya berisi NS01 asli.
 * Selain itu SELURUH rollback ditolak sebelum ada perubahan apa pun: guard ada di
 * down() ketiga migration, dan C adalah yang pertama di-rollback (C → B → A).
 *
 * Kelas ini memakai migrator sungguhan (DDL tidak dapat dibungkus transaksi) dan
 * migrate:fresh di awal/akhir setiap test pada nayla_service_test (dijamin
 * Tests\TestCase).
 */
class BranchRollbackSafetyTest extends TestCase
{
    use BranchMigrationHelpers;

    private int $adminId;

    private int $teknisiId;

    protected function setUp(): void
    {
        parent::setUp();

        $this->migrateFreshFoundation();

        // Kondisi setelah migration di development: 1 Admin + 1 Teknisi tertaut ke NS01.
        $this->adminId = $this->insertUser('admin', $this->ns01Id());
        $this->teknisiId = $this->insertUser('teknisi', $this->ns01Id());
    }

    protected function tearDown(): void
    {
        Artisan::call('migrate:fresh');

        parent::tearDown();
    }

    /**
     * Seluruh keadaan database yang relevan: tabel, struktur, data, dan catatan migration.
     *
     * @return array<string, mixed>
     */
    private function databaseState(): array
    {
        $tables = collect(DB::select('SHOW TABLES'))->map(fn ($row) => array_values((array) $row)[0])->sort()->values()->all();
        $ddl = fn (string $table) => in_array($table, $tables, true)
            ? preg_replace('/ AUTO_INCREMENT=\d+/', '', array_values((array) DB::selectOne("SHOW CREATE TABLE `{$table}`"))[1])
            : null;

        return [
            'tables' => $tables,
            'users_ddl' => $ddl('users'),
            'branches_ddl' => $ddl('branches'),
            'users' => $this->snapshot('users'),
            'branches' => in_array('branches', $tables, true) ? $this->snapshot('branches') : null,
            'migrations' => DB::table('migrations')->orderBy('id')->get(['migration', 'batch'])->map(fn ($row) => (array) $row)->all(),
        ];
    }

    /**
     * @param  array<string, mixed>  $options
     */
    private function rollbackExpectingRefusal(array $options): string
    {
        try {
            Artisan::call('migrate:rollback', $options);
        } catch (RuntimeException $e) {
            return $e->getMessage();
        } catch (Throwable $e) {
            $this->fail('Kegagalan tak terduga: '.$e::class.': '.$e->getMessage());
        }

        $this->fail('Rollback seharusnya ditolak.');
    }

    /**
     * Tujuh syarat setelah rollback ditolak.
     *
     * @param  array<string, mixed>  $before
     */
    private function assertNothingChanged(array $before): void
    {
        $after = $this->databaseState();

        // 1. Tabel branches masih ada.
        $this->assertTrue(Schema::hasTable('branches'), 'Tabel branches tidak boleh terhapus.');
        // 2. Seluruh data cabang identik.
        $this->assertSame($before['branches'], $after['branches'], 'Data cabang harus identik.');
        // 3. Kolom users.branch_id masih ada.
        $this->assertTrue(Schema::hasColumn('users', 'branch_id'), 'Kolom users.branch_id tidak boleh hilang.');
        // 4. branch_id kedua akun tidak berubah.
        $this->assertSame($this->ns01Id(), (int) DB::table('users')->where('id', $this->adminId)->value('branch_id'));
        $this->assertSame($this->ns01Id(), (int) DB::table('users')->where('id', $this->teknisiId)->value('branch_id'));
        // 5. email, password, role, is_active, updated_at (dan seluruh kolom lain) identik.
        $this->assertSame($before['users'], $after['users'], 'Data akun harus identik.');
        // 6. Ketiga migration masih tercatat (Ran), batch tidak berubah.
        $this->assertSame($before['migrations'], $after['migrations'], 'Catatan migration harus identik.');
        foreach ([self::MIGRATION_A, self::MIGRATION_B, self::MIGRATION_C] as $migration) {
            $this->assertContains($migration, array_column($after['migrations'], 'migration'));
        }
        // 7. Tidak ada perubahan parsial pada struktur database.
        $this->assertSame($before['tables'], $after['tables'], 'Daftar tabel harus identik.');
        $this->assertSame($before['users_ddl'], $after['users_ddl'], 'Struktur users harus identik.');
        $this->assertSame($before['branches_ddl'], $after['branches_ddl'], 'Struktur branches harus identik.');
    }

    // --- A. Rollback normal ----------------------------------------------------------

    public function test_full_rollback_with_only_original_ns01_restores_pre_migration_structure(): void
    {
        // Struktur sebelum fondasi: rollback dari database bersih (hanya NS01, tanpa akun).
        DB::table('users')->delete();
        $this->assertSame(0, Artisan::call('migrate:rollback', ['--step' => 3]));
        $preMigration = $this->databaseState();
        $this->assertNotContains('branches', $preMigration['tables']);
        $this->assertStringNotContainsString('branch_id', $preMigration['users_ddl']);

        // Akun lama tanpa cabang → migrate A, B, C → tertaut ke NS01.
        $admin = $this->insertUser('admin');
        $teknisi = $this->insertUser('teknisi');
        $usersBefore = $this->snapshot('users');
        $this->assertSame(0, $this->migrateFoundation());
        $this->assertSame($this->ns01Id(), (int) DB::table('users')->where('id', $admin)->value('branch_id'));
        $this->assertSame($this->ns01Id(), (int) DB::table('users')->where('id', $teknisi)->value('branch_id'));

        // Rollback C → B → A berhasil dan struktur kembali persis seperti sebelum migration.
        $this->assertSame(0, Artisan::call('migrate:rollback', ['--step' => 3]));

        $restored = $this->databaseState();
        $this->assertSame($preMigration['tables'], $restored['tables']);
        $this->assertSame($preMigration['users_ddl'], $restored['users_ddl']);
        $this->assertSame($preMigration['migrations'], $restored['migrations']);
        $this->assertSame($usersBefore, $restored['users'], 'Data akun kembali identik dengan sebelum migration.');
    }

    public function test_rollback_with_empty_branches_table_is_allowed(): void
    {
        Artisan::call('migrate:rollback', ['--step' => 2]); // C, B (hanya NS01 → aman)
        DB::table('branches')->delete();

        $this->migration(self::MIGRATION_A)->down();

        $this->assertFalse(Schema::hasTable('branches'));
    }

    // --- B. Rollback ditolak sebelum perubahan apa pun -------------------------------

    /**
     * @return array<string, array{\Closure(self): void, string}>
     */
    public static function unsafeBranchStates(): array
    {
        return [
            'ada NS02' => [
                fn (self $t) => $t->createBranch('NS02', 'Cabang Uji Kedua'),
                'berisi 2 cabang (NS01, NS02)',
            ],
            'ada NS03' => [
                fn (self $t) => $t->createBranch('NS03', 'Cabang Uji Ketiga', false),
                'berisi 2 cabang (NS01, NS03)',
            ],
            'ada NS02 dan NS03' => [
                function (self $t) {
                    $t->createBranch('NS02', 'Cabang Uji Kedua');
                    $t->createBranch('NS03', 'Cabang Uji Ketiga');
                },
                'berisi 3 cabang (NS01, NS02, NS03)',
            ],
            'nama NS01 berubah' => [
                fn () => DB::table('branches')->where('code', 'NS01')->update(['name' => 'Nayla Service – Cabang Baru']),
                'identitas cabang NS01 tidak lagi sesuai ADR-001',
            ],
            'nama NS01 memakai "-"' => [
                fn () => DB::table('branches')->where('code', 'NS01')->update(['name' => 'Nayla Service - Cabang ITC']),
                'identitas cabang NS01 tidak lagi sesuai ADR-001',
            ],
            'NS01 nonaktif' => [
                fn () => DB::table('branches')->where('code', 'NS01')->update(['is_active' => false]),
                'identitas cabang NS01 tidak lagi sesuai ADR-001',
            ],
            'kode NS01 huruf kecil' => [
                fn () => DB::table('branches')->where('code', 'NS01')->update(['code' => 'ns01']),
                'identitas cabang NS01 tidak lagi sesuai ADR-001',
            ],
        ];
    }

    /**
     * @param  \Closure(self): void  $makeUnsafe
     */
    #[DataProvider('unsafeBranchStates')]
    public function test_full_rollback_is_refused_before_any_change(\Closure $makeUnsafe, string $reason): void
    {
        $makeUnsafe($this);
        $before = $this->databaseState();

        $message = $this->rollbackExpectingRefusal(['--step' => 3]);

        // Ditolak oleh C — migration pertama dalam urutan rollback — sebelum B menghapus kolom.
        $this->assertStringContainsString('Rollback assign_existing_staff_to_first_branch dibatalkan', $message);
        $this->assertStringContainsString($reason, $message);
        $this->assertStringContainsString('Tidak ada tabel, kolom, atau data yang diubah', $message);
        $this->assertNothingChanged($before);
    }

    public function test_rollback_of_c_alone_is_refused_when_unsafe(): void
    {
        $this->createBranch('NS02', 'Cabang Uji Kedua');
        $before = $this->databaseState();

        $message = $this->rollbackExpectingRefusal(['--step' => 1]);

        $this->assertStringContainsString('Rollback assign_existing_staff_to_first_branch dibatalkan', $message);
        $this->assertNothingChanged($before);
    }

    // --- C. Rollback Migration B secara individual -----------------------------------

    public function test_individual_rollback_of_b_is_refused_when_ns02_exists(): void
    {
        $this->createBranch('NS02', 'Cabang Uji Kedua');
        $before = $this->databaseState();

        // Lewat migrator, hanya file Migration B.
        $message = $this->rollbackExpectingRefusal(['--path' => 'database/migrations/'.self::MIGRATION_B.'.php']);
        $this->assertStringContainsString('Rollback add_branch_id_to_users_table dibatalkan', $message);
        $this->assertStringContainsString('berisi 2 cabang (NS01, NS02)', $message);
        $this->assertNothingChanged($before);

        // Langsung memanggil down() Migration B.
        try {
            $this->migration(self::MIGRATION_B)->down();
            $this->fail('down() Migration B seharusnya ditolak.');
        } catch (RuntimeException $e) {
            $this->assertStringContainsString('Rollback add_branch_id_to_users_table dibatalkan', $e->getMessage());
        }
        $this->assertNothingChanged($before);
    }

    public function test_individual_rollback_of_b_is_allowed_with_only_original_ns01(): void
    {
        $this->migration(self::MIGRATION_B)->down();

        $this->assertFalse(Schema::hasColumn('users', 'branch_id'));
        $this->assertTrue(Schema::hasTable('branches'));
    }

    // --- Migration A tetap terlindungi -----------------------------------------------

    public function test_individual_rollback_of_a_is_refused_when_unsafe(): void
    {
        Artisan::call('migrate:rollback', ['--step' => 2]); // C, B (masih aman: hanya NS01)
        $this->createBranch('NS02', 'Cabang Uji Kedua');
        $branchesBefore = $this->snapshot('branches');

        try {
            $this->migration(self::MIGRATION_A)->down();
            $this->fail('down() Migration A seharusnya ditolak.');
        } catch (RuntimeException $e) {
            $this->assertStringContainsString('Rollback create_branches_table dibatalkan', $e->getMessage());
            $this->assertStringContainsString('berisi 2 cabang (NS01, NS02)', $e->getMessage());
        }

        $this->assertTrue(Schema::hasTable('branches'));
        $this->assertSame($branchesBefore, $this->snapshot('branches'));
    }

    public function test_individual_rollback_of_a_is_blocked_by_foreign_key_still_referencing_branches(): void
    {
        // Migration B masih terpasang: users.branch_id → branches.id (RESTRICT).
        $before = $this->databaseState();

        try {
            $this->migration(self::MIGRATION_A)->down();
            $this->fail('DROP TABLE branches seharusnya ditolak oleh foreign key.');
        } catch (QueryException $e) {
            $this->assertStringContainsStringIgnoringCase('foreign key', $e->getMessage());
        }

        $this->assertNothingChanged($before);
    }
}
