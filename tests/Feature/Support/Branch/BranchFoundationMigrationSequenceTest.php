<?php

namespace Tests\Feature\Support\Branch;

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use RuntimeException;
use Tests\Feature\Support\Branch\Concerns\BranchMigrationHelpers;
use Tests\TestCase;
use Throwable;

/**
 * Urutan Migration A → B → C dijalankan oleh migrator Laravel sungguhan pada
 * data yang mirip database development (ADR-001 §7.2).
 *
 * Kelas ini sengaja TIDAK memakai RefreshDatabase: ALTER/CREATE TABLE di MySQL
 * melakukan implicit commit sehingga tidak bisa dibungkus transaksi. Setiap test
 * memulai dan mengakhiri dengan migrate:fresh pada nayla_service_test
 * (database dijamin oleh Tests\TestCase), sehingga test lain tetap menerima
 * database kosong yang sudah termigrasi penuh.
 */
class BranchFoundationMigrationSequenceTest extends TestCase
{
    use BranchMigrationHelpers;

    protected function setUp(): void
    {
        parent::setUp();

        $this->migrateFreshFoundation();
    }

    protected function tearDown(): void
    {
        Artisan::call('migrate:fresh');

        parent::tearDown();
    }

    /** Skenario development: 1 Admin + 1 Teknisi lama tanpa cabang. */
    public function test_existing_admin_and_teknisi_are_preserved_and_linked_to_ns01(): void
    {
        Artisan::call('migrate:rollback', ['--step' => 2]); // C lalu B
        $this->assertFalse(Schema::hasColumn('users', 'branch_id'));

        $admin = $this->insertUser('admin');
        $teknisi = $this->insertUser('teknisi');
        $before = $this->preservedAttributes();

        $this->assertSame(0, $this->migrateFoundation());

        // Migration B: struktur ada, data akun utuh.
        $this->assertTrue(Schema::hasColumn('users', 'branch_id'));
        // Migration C: keduanya terhubung ke NS01.
        $this->assertSame($this->ns01Id(), (int) DB::table('users')->where('id', $admin)->value('branch_id'));
        $this->assertSame($this->ns01Id(), (int) DB::table('users')->where('id', $teknisi)->value('branch_id'));
        // email, password, role, is_active, updated_at (dan created_at) identik.
        $this->assertSame($before, $this->preservedAttributes());
        $this->assertSame(2, DB::table('users')->count());
        $this->assertMigrationsRan([self::MIGRATION_A, self::MIGRATION_B, self::MIGRATION_C]);
    }

    /** Migration B sendiri tidak mengubah data akun. */
    public function test_migration_b_alone_keeps_all_account_data(): void
    {
        Artisan::call('migrate:rollback', ['--step' => 2]);
        $this->insertUser('admin');
        $this->insertUser('teknisi');
        $before = $this->snapshot('users');

        $this->migration(self::MIGRATION_B)->up();

        $after = $this->snapshot('users');
        foreach ($after as $i => $row) {
            $this->assertNull($row['branch_id']);
            unset($row['branch_id']);
            $this->assertSame($before[$i], $row, 'Migration B hanya boleh menambah kolom.');
        }
    }

    /** Migration C gagal → tidak ada perubahan akun; C tidak tercatat dan dapat dijalankan ulang. */
    public function test_failed_migration_c_leaves_accounts_unchanged_and_pending(): void
    {
        Artisan::call('migrate:rollback', ['--step' => 2]);
        $this->insertUser('admin');
        $second = $this->insertUser('admin');
        $this->insertUser('teknisi');
        $before = $this->snapshot('users');

        $error = $this->migrateExpectingFailure();

        $this->assertStringContainsString('role admin memiliki 2 akun', $error);
        $this->assertTrue(Schema::hasColumn('users', 'branch_id'), 'Migration B sudah ter-commit.');
        $this->assertMigrationsRan([self::MIGRATION_A, self::MIGRATION_B]);
        $this->assertMigrationPending(self::MIGRATION_C);

        $after = array_map(function (array $row) {
            $this->assertNull($row['branch_id']);
            unset($row['branch_id']);

            return $row;
        }, $this->snapshot('users'));
        $this->assertSame($before, $after);

        // Setelah kondisi diperbaiki (di luar migration), C dapat dijalankan ulang.
        DB::table('users')->where('id', $second)->delete();
        $this->assertSame(0, $this->migrateFoundation());
        $this->assertSame(2, DB::table('users')->where('branch_id', $this->ns01Id())->count());
    }

    /** A6: tabel branches sudah ada dari kegagalan sebelumnya dengan NS01 yang salah. */
    public function test_migration_a_fails_on_preexisting_wrong_ns01_without_touching_it(): void
    {
        Artisan::call('migrate:rollback', ['--step' => 3]); // C, B, A
        $this->assertFalse(Schema::hasTable('branches'));

        Schema::create('branches', function (Blueprint $table) {
            $table->id();
            $table->string('code', 20)->unique();
            $table->string('name', 100);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });
        $this->createBranch('NS01', 'Nayla Service - Cabang ITC');
        $before = $this->snapshot('branches');

        $error = $this->migrateExpectingFailure();

        $this->assertStringContainsString('cabang NS01 sudah ada dengan identitas berbeda', $error);
        $this->assertSame($before, $this->snapshot('branches'));
        $this->assertMigrationPending(self::MIGRATION_A);
        $this->assertFalse(Schema::hasColumn('users', 'branch_id'), 'Migration B tidak boleh berjalan setelah A gagal.');
    }

    public function test_full_rollback_and_remigrate_are_reversible(): void
    {
        Artisan::call('migrate:rollback', ['--step' => 3]);

        $this->assertFalse(Schema::hasTable('branches'));
        $this->assertFalse(Schema::hasColumn('users', 'branch_id'));

        $this->assertSame(0, $this->migrateFoundation());

        $this->assertTrue(Schema::hasTable('branches'));
        $this->assertTrue(Schema::hasColumn('users', 'branch_id'));
        $this->assertSame(1, DB::table('branches')->where('code', 'NS01')->count());
    }

    private function migrateExpectingFailure(): string
    {
        try {
            $exit = $this->migrateFoundation();
        } catch (RuntimeException $e) {
            return $e->getMessage();
        } catch (Throwable $e) {
            $this->fail('Kegagalan tak terduga: '.$e::class.': '.$e->getMessage());
        }

        $this->assertNotSame(0, $exit, 'migrate seharusnya gagal.');

        return Artisan::output();
    }

    /** @param list<string> $migrations */
    private function assertMigrationsRan(array $migrations): void
    {
        $ran = DB::table('migrations')->pluck('migration')->all();

        foreach ($migrations as $migration) {
            $this->assertContains($migration, $ran);
        }
    }

    private function assertMigrationPending(string $migration): void
    {
        $this->assertNotContains($migration, DB::table('migrations')->pluck('migration')->all());
    }
}
