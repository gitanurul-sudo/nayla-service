<?php

namespace Tests\Feature\Support\Branch;

use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\Feature\Support\Branch\Concerns\BranchMigrationHelpers;
use Tests\TestCase;

/**
 * Migration B — struktur users.branch_id (ADR-001 §7.1, §7.2).
 * Integritas data akun saat Migration B dijalankan pada data nyata diuji di
 * BranchFoundationMigrationSequenceTest.
 */
class UsersBranchColumnTest extends TestCase
{
    use BranchMigrationHelpers;
    use RefreshDatabase;

    public function test_branch_id_column_is_nullable_unsigned_big_integer(): void
    {
        $column = collect(Schema::getColumns('users'))->firstWhere('name', 'branch_id');

        $this->assertNotNull($column, 'Kolom users.branch_id wajib ada.');
        $this->assertTrue($column['nullable'], 'users.branch_id nullable di database (Owner kelak).');
        $this->assertSame('bigint unsigned', $column['type']);
        $this->assertNull($column['default']);
    }

    public function test_branch_id_has_restrict_foreign_key_to_branches(): void
    {
        $foreignKeys = collect(Schema::getForeignKeys('users'))
            ->filter(fn (array $fk) => $fk['columns'] === ['branch_id'])
            ->values();

        $this->assertCount(1, $foreignKeys);
        $this->assertSame('branches', $foreignKeys[0]['foreign_table']);
        $this->assertSame(['id'], $foreignKeys[0]['foreign_columns']);
        $this->assertSame('restrict', $foreignKeys[0]['on_delete']);
    }

    public function test_branch_id_has_non_unique_index(): void
    {
        $index = collect(Schema::getIndexes('users'))->first(fn (array $i) => $i['columns'] === ['branch_id']);

        $this->assertNotNull($index, 'users.branch_id wajib ber-index.');
        $this->assertSame('users_branch_id_index', $index['name']);
        $this->assertFalse($index['unique'], 'Index cabang tidak boleh membatasi jumlah akun per cabang.');
    }

    public function test_branch_referenced_by_a_user_cannot_be_deleted(): void
    {
        $this->insertUser('admin', $this->ns01Id());

        try {
            DB::table('branches')->where('code', 'NS01')->delete();
            $this->fail('Cabang yang dipakai akun seharusnya tidak dapat dihapus (ON DELETE RESTRICT).');
        } catch (QueryException $e) {
            $this->assertStringContainsString('foreign key constraint fails', $e->getMessage());
        }

        $this->assertSame(1, DB::table('branches')->where('code', 'NS01')->count());
    }

    public function test_branch_id_must_reference_an_existing_branch(): void
    {
        $this->expectException(QueryException::class);

        $this->insertUser('admin', 999999);
    }

    public function test_account_without_branch_is_allowed_by_database(): void
    {
        // Aplikasi yang menolak akun tanpa cabang (ADR-001 §7.3 A), bukan constraint database.
        $id = $this->insertUser('admin');

        $this->assertNull(DB::table('users')->where('id', $id)->value('branch_id'));
    }

    public function test_updated_at_has_no_automatic_on_update_clause(): void
    {
        // Menjamin ALTER/UPDATE branch_id tidak mengubah updated_at secara diam-diam.
        $create = (array) DB::selectOne('SHOW CREATE TABLE users');
        $ddl = strtolower((string) end($create));

        $this->assertStringNotContainsString('on update current_timestamp', $ddl);
    }
}
