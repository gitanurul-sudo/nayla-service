<?php

namespace Tests\Feature\Support\Branch;

use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Feature\Support\Branch\Concerns\BranchMigrationHelpers;
use Tests\TestCase;

/**
 * Migration A — tabel branches dan cabang pertama NS01 (ADR-001 §7.2, OD-34).
 * Skenario A1–A6: docs/implementation/PHASE-2-ROADMAP.md §3, slice 2.1.
 */
class BranchInitializationTest extends TestCase
{
    use BranchMigrationHelpers;
    use RefreshDatabase;

    public function test_branches_table_structure(): void
    {
        $columns = collect(Schema::getColumns('branches'))->keyBy('name');

        $this->assertSame(['id', 'code', 'name', 'address', 'is_active', 'sells_parts', 'created_at', 'updated_at'], $columns->keys()->all());
        // Slice 4 (OD-05): alamat toko opsional untuk halaman cek status.
        $this->assertTrue($columns['address']['nullable']);
        $this->assertFalse($columns['code']['nullable']);
        $this->assertFalse($columns['name']['nullable']);
        $this->assertFalse($columns['is_active']['nullable']);

        $codeIndex = collect(Schema::getIndexes('branches'))->first(fn (array $index) => $index['columns'] === ['code']);

        $this->assertNotNull($codeIndex, 'Kolom code wajib ber-index.');
        $this->assertTrue($codeIndex['unique'], 'Kode cabang wajib unik.');
    }

    public function test_branch_code_is_unique(): void
    {
        $this->expectException(QueryException::class);

        $this->createBranch('NS01', 'Duplikat');
    }

    /** A1 */
    public function test_a1_new_database_has_ns01_with_exact_identity(): void
    {
        $branches = DB::table('branches')->get();

        $this->assertCount(1, $branches);
        $this->assertSame('NS01', $branches[0]->code);
        $this->assertSame(self::NS01_NAME, $branches[0]->name);
        // Byte UTF-8 en dash (E2 80 93): 26 karakter, 28 byte.
        $this->assertStringContainsString("\xE2\x80\x93", $branches[0]->name);
        $this->assertSame(26, mb_strlen($branches[0]->name));
        $this->assertSame(28, strlen($branches[0]->name));
        $this->assertSame(1, (int) $branches[0]->is_active);
        $this->assertNotNull($branches[0]->created_at);
    }

    /** A1 / A6: tabel sudah ada tetapi NS01 belum ada → disisipkan. */
    public function test_a1_inserts_ns01_when_table_exists_without_it(): void
    {
        DB::table('branches')->delete();

        $this->runMigration(self::MIGRATION_A);

        $branch = DB::table('branches')->first();

        $this->assertSame(1, DB::table('branches')->count());
        $this->assertSame('NS01', $branch->code);
        $this->assertSame(self::NS01_NAME, $branch->name);
        $this->assertSame(1, (int) $branch->is_active);
    }

    /** A2 / A6: dijalankan ulang dengan NS01 benar dan tabel sudah ada → tidak ada perubahan. */
    public function test_a2_rerun_with_valid_ns01_changes_nothing(): void
    {
        $before = $this->snapshot('branches');

        $this->runMigration(self::MIGRATION_A);
        $this->runMigration(self::MIGRATION_A);

        $this->assertSame($before, $this->snapshot('branches'));
    }

    /** A3 */
    public function test_a3_fails_when_ns01_has_a_different_name(): void
    {
        DB::table('branches')->where('code', 'NS01')->update(['name' => 'Nayla Service – Cabang Lain']);
        $before = $this->snapshot('branches');

        $message = $this->runFailingMigration(self::MIGRATION_A);

        $this->assertStringContainsString('NS01', $message);
        $this->assertStringContainsString('nama tersimpan "Nayla Service – Cabang Lain"', $message);
        $this->assertStringContainsString(self::NS01_NAME, $message);
        $this->assertSame($before, $this->snapshot('branches'));
    }

    /** A4: perbandingan ketat, bukan collation MySQL. */
    #[DataProvider('nearlyMatchingNames')]
    public function test_a4_fails_on_case_or_dash_differences(string $name): void
    {
        DB::table('branches')->where('code', 'NS01')->update(['name' => $name]);
        $before = $this->snapshot('branches');

        $message = $this->runFailingMigration(self::MIGRATION_A);

        $this->assertStringContainsString('nama tersimpan', $message);
        $this->assertSame($before, $this->snapshot('branches'));
    }

    public static function nearlyMatchingNames(): array
    {
        return [
            'huruf kecil' => ['nayla service – cabang itc'],
            'huruf besar' => ['NAYLA SERVICE – CABANG ITC'],
            'tanda hubung "-"' => ['Nayla Service - Cabang ITC'],
            'em dash' => ["Nayla Service \u{2014} Cabang ITC"],
            'spasi di akhir' => ['Nayla Service – Cabang ITC '],
        ];
    }

    /** A5 */
    public function test_a5_fails_when_ns01_is_inactive(): void
    {
        DB::table('branches')->where('code', 'NS01')->update(['is_active' => false]);
        $before = $this->snapshot('branches');

        $message = $this->runFailingMigration(self::MIGRATION_A);

        $this->assertStringContainsString('status nonaktif', $message);
        $this->assertSame($before, $this->snapshot('branches'));
    }

    /** Tambahan: kode yang hanya cocok karena collation tidak peka huruf besar/kecil. */
    public function test_fails_when_code_matches_only_case_insensitively(): void
    {
        DB::table('branches')->where('code', 'NS01')->update(['code' => 'ns01']);
        $before = $this->snapshot('branches');

        $message = $this->runFailingMigration(self::MIGRATION_A);

        $this->assertStringContainsString('kode tersimpan "ns01"', $message);
        $this->assertSame($before, $this->snapshot('branches'));
    }

    public function test_other_branches_are_never_modified(): void
    {
        $this->createBranch('NS02', 'Cabang Uji', false);
        $before = $this->snapshot('branches');

        $this->runMigration(self::MIGRATION_A);

        $this->assertSame($before, $this->snapshot('branches'));
    }
}
