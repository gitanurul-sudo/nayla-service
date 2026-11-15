<?php

namespace Tests\Feature\Support\Branch;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Feature\Support\Branch\Concerns\BranchMigrationHelpers;
use Tests\TestCase;

/**
 * Migration C — akun staf yang ada dihubungkan ke NS01 (ADR-001 §7.2, OD-35).
 * Skenario C1–C13: docs/implementation/PHASE-2-ROADMAP.md §3, slice 2.1.
 *
 * Setiap kasus gagal membuktikan tidak ada satu pun baris users yang berubah
 * (snapshot seluruh kolom sebelum/sesudah).
 */
class StaffBranchAssignmentMigrationTest extends TestCase
{
    use BranchMigrationHelpers;
    use RefreshDatabase;

    /** C1 */
    public function test_c1_no_accounts_succeeds_without_changes(): void
    {
        $this->runMigration(self::MIGRATION_C);

        $this->assertSame(0, DB::table('users')->count());
    }

    /** C2 */
    public function test_c2_one_admin_and_one_teknisi_without_branch_are_assigned_to_ns01(): void
    {
        $admin = $this->insertUser('admin');
        $teknisi = $this->insertUser('teknisi');
        $before = $this->preservedAttributes();

        $this->runMigration(self::MIGRATION_C);

        $this->assertSame($this->ns01Id(), (int) $this->branchOf($admin));
        $this->assertSame($this->ns01Id(), (int) $this->branchOf($teknisi));
        $this->assertSame($before, $this->preservedAttributes(), 'email/password/role/is_active/updated_at harus identik.');
    }

    /** C3 */
    public function test_c3_admin_already_on_ns01_is_left_untouched(): void
    {
        $this->insertUser('admin', $this->ns01Id());
        $before = $this->snapshot('users');

        $this->runMigration(self::MIGRATION_C);

        $this->assertSame($before, $this->snapshot('users'));
    }

    /** C4 */
    public function test_c4_only_the_unassigned_teknisi_is_filled(): void
    {
        $admin = $this->insertUser('admin', $this->ns01Id());
        $teknisi = $this->insertUser('teknisi');
        $adminBefore = $this->snapshot('users')[0];
        $preserved = $this->preservedAttributes();

        $this->runMigration(self::MIGRATION_C);

        $this->assertSame($adminBefore, $this->snapshot('users')[0], 'Akun admin tidak boleh tersentuh.');
        $this->assertSame($this->ns01Id(), (int) $this->branchOf($teknisi));
        $this->assertSame($this->ns01Id(), (int) $this->branchOf($admin));
        $this->assertSame($preserved, $this->preservedAttributes());
    }

    /**
     * C5–C10: kondisi yang wajib gagal tanpa perubahan.
     *
     * @param  callable(self): void  $arrange
     */
    #[DataProvider('failingAccountStates')]
    public function test_c5_to_c10_invalid_account_states_fail_without_any_change(callable $arrange, string $expected): void
    {
        $arrange($this);
        $before = $this->snapshot('users');

        $message = $this->runFailingMigration(self::MIGRATION_C);

        $this->assertStringContainsString('tidak ada data akun yang diubah', $message);
        $this->assertStringContainsString($expected, $message);
        $this->assertSame($before, $this->snapshot('users'));
    }

    public static function failingAccountStates(): array
    {
        return [
            'C5: 1 admin NS01 + 1 admin NULL' => [
                fn (self $t) => [$t->insertUser('admin', $t->ns01Id()), $t->insertUser('admin')],
                'role admin memiliki 2 akun (branch_id kosong: 1, NS01: 1, cabang lain: 0)',
            ],
            'C6: 2 admin NS01' => [
                fn (self $t) => [$t->insertUser('admin', $t->ns01Id()), $t->insertUser('admin', $t->ns01Id())],
                'role admin memiliki 2 akun (branch_id kosong: 0, NS01: 2, cabang lain: 0)',
            ],
            'C7: 2 admin NULL' => [
                fn (self $t) => [$t->insertUser('admin'), $t->insertUser('admin')],
                'role admin memiliki 2 akun (branch_id kosong: 2, NS01: 0, cabang lain: 0)',
            ],
            'C8: 1 admin NULL + 2 teknisi NULL (admin juga tidak diisi)' => [
                fn (self $t) => [$t->insertUser('admin'), $t->insertUser('teknisi'), $t->insertUser('teknisi')],
                'role teknisi memiliki 2 akun (branch_id kosong: 2, NS01: 0, cabang lain: 0)',
            ],
            'C9: 1 admin cabang lain' => [
                fn (self $t) => $t->insertUser('admin', $t->createBranch('NS02', 'Cabang Uji Kedua')),
                'role admin: satu akun sudah terhubung ke cabang lain (branch_id kosong: 0, NS01: 0, cabang lain: 1)',
            ],
            'C9b: 3 teknisi campuran (NULL, NS01, cabang lain)' => [
                fn (self $t) => [
                    $t->insertUser('teknisi'),
                    $t->insertUser('teknisi', $t->ns01Id()),
                    $t->insertUser('teknisi', $t->createBranch('NS02', 'Cabang Uji Kedua')),
                ],
                'role teknisi memiliki 3 akun (branch_id kosong: 1, NS01: 1, cabang lain: 1)',
            ],
            'C10: role tak dikenal' => [
                fn (self $t) => [$t->insertUser('admin'), $t->insertUser('owner')],
                '1 akun memiliki role selain admin/teknisi (owner)',
            ],
            'C10b: role beda huruf besar/kecil' => [
                fn (self $t) => $t->insertUser('Admin'),
                '1 akun memiliki role selain admin/teknisi (Admin)',
            ],
        ];
    }

    /**
     * C11: NS01 tidak ada / nonaktif / nama berbeda.
     *
     * @param  callable(self): void  $breakBranch
     */
    #[DataProvider('invalidFirstBranch')]
    public function test_c11_invalid_ns01_fails_without_any_change(callable $breakBranch, string $expected): void
    {
        $this->insertUser('admin');
        $this->insertUser('teknisi');
        $breakBranch($this);
        $before = $this->snapshot('users');

        $message = $this->runFailingMigration(self::MIGRATION_C);

        $this->assertStringContainsString($expected, $message);
        $this->assertSame($before, $this->snapshot('users'));
    }

    public static function invalidFirstBranch(): array
    {
        return [
            'NS01 tidak ada' => [
                fn () => DB::table('branches')->where('code', 'NS01')->delete(),
                'cabang NS01 tidak ditemukan',
            ],
            'NS01 nonaktif' => [
                fn () => DB::table('branches')->where('code', 'NS01')->update(['is_active' => false]),
                'cabang NS01 nonaktif',
            ],
            'NS01 nama berbeda' => [
                fn () => DB::table('branches')->where('code', 'NS01')->update(['name' => 'Nayla Service - Cabang ITC']),
                'identitas cabang NS01 tidak sesuai',
            ],
        ];
    }

    /** C12 */
    public function test_c12_rerun_after_success_changes_nothing(): void
    {
        $this->insertUser('admin');
        $this->insertUser('teknisi');
        $this->runMigration(self::MIGRATION_C);
        $after = $this->snapshot('users');

        $this->runMigration(self::MIGRATION_C);

        $this->assertSame($after, $this->snapshot('users'));
    }

    /** C13 */
    public function test_c13_failure_message_is_informative_without_sensitive_data(): void
    {
        $this->insertUser('admin', email: 'rahasia.admin@contoh.test');
        $this->insertUser('admin', $this->ns01Id(), email: 'rahasia.kedua@contoh.test');

        $message = $this->runFailingMigration(self::MIGRATION_C);

        $this->assertStringContainsString('assign_existing_staff_to_first_branch', $message);
        $this->assertStringContainsString('role admin', $message);
        $this->assertStringContainsString('branch_id kosong: 1, NS01: 1, cabang lain: 0', $message);
        $this->assertStringNotContainsString('rahasia', $message);
        $this->assertStringNotContainsString('@', $message);
        $this->assertStringNotContainsString(self::SAMPLE_HASH, $message);
        $this->assertStringNotContainsString('$2y$', $message);
    }

    public function test_inactive_account_is_still_assigned_and_stays_inactive(): void
    {
        $id = $this->insertUser('teknisi');
        DB::table('users')->where('id', $id)->update(['is_active' => false]);
        $before = $this->preservedAttributes();

        $this->runMigration(self::MIGRATION_C);

        $this->assertSame($this->ns01Id(), (int) $this->branchOf($id));
        $this->assertSame($before, $this->preservedAttributes());
        $this->assertSame(0, (int) DB::table('users')->where('id', $id)->value('is_active'));
    }

    public function test_assignment_does_not_depend_on_account_ids(): void
    {
        // Id tinggi dan tidak berurutan: membuktikan tidak ada id akun hardcoded.
        // (Tanpa ALTER TABLE, karena DDL akan meng-commit transaksi RefreshDatabase.)
        $teknisi = $this->insertUser('teknisi');
        DB::table('users')->where('id', $teknisi)->update(['id' => 7349]);
        $teknisi = 7349;
        $admin = $this->insertUser('admin');
        DB::table('users')->where('id', $admin)->update(['id' => 5021]);
        $admin = 5021;

        $this->runMigration(self::MIGRATION_C);

        $this->assertSame($this->ns01Id(), (int) $this->branchOf($admin));
        $this->assertSame($this->ns01Id(), (int) $this->branchOf($teknisi));
    }

    private function branchOf(int $userId): mixed
    {
        return DB::table('users')->where('id', $userId)->value('branch_id');
    }
}
