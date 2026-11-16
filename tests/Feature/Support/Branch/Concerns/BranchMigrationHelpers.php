<?php

namespace Tests\Feature\Support\Branch\Concerns;

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\AssertionFailedError;
use RuntimeException;

/**
 * Alat bantu pengujian Migration A/B/C fondasi cabang (ADR-001 §7.2).
 * Hanya dipakai di database nayla_service_test (dijaga Tests\TestCase).
 */
trait BranchMigrationHelpers
{
    protected const MIGRATION_A = '2026_11_15_000001_create_branches_table';

    protected const MIGRATION_B = '2026_11_15_000002_add_branch_id_to_users_table';

    protected const MIGRATION_C = '2026_11_15_000003_assign_existing_staff_to_first_branch';

    /** "Nayla Service – Cabang ITC" dengan en dash (U+2013). */
    protected const NS01_NAME = "Nayla Service \u{2013} Cabang ITC";

    /** Hash bcrypt contoh; nilainya tidak penting, hanya harus tetap identik. */
    protected const SAMPLE_HASH = '$2y$04$abcdefghijklmnopqrstuuJ8m2W0sKQ0sQ0yHk2b1kR3l5yV4m3Ue';

    /**
     * Migration sampai dengan Migration C. Pengujian fondasi memakai daftar ini
     * agar A/B/C tetap menjadi migration terakhir (asumsi --step), walaupun
     * migration modul baru (mis. customers) ditambahkan setelahnya.
     *
     * @return list<string>
     */
    protected function foundationMigrationPaths(): array
    {
        $paths = [];

        foreach (glob(database_path('migrations/*.php')) ?: [] as $file) {
            if (strcmp(basename($file, '.php'), self::MIGRATION_C) <= 0) {
                $paths[] = 'database/migrations/'.basename($file);
            }
        }

        sort($paths);

        return $paths;
    }

    protected function migrateFreshFoundation(): int
    {
        return Artisan::call('migrate:fresh', ['--path' => $this->foundationMigrationPaths()]);
    }

    protected function migrateFoundation(): int
    {
        return Artisan::call('migrate', ['--path' => $this->foundationMigrationPaths()]);
    }

    protected function migration(string $name): Migration
    {
        return require database_path("migrations/{$name}.php");
    }

    protected function runMigration(string $name): void
    {
        $this->migration($name)->up();
    }

    /**
     * Menjalankan migration yang diharapkan gagal dan mengembalikan pesannya.
     */
    protected function runFailingMigration(string $name): string
    {
        try {
            $this->runMigration($name);
        } catch (RuntimeException $e) {
            return $e->getMessage();
        }

        throw new AssertionFailedError("Migration {$name} seharusnya gagal, tetapi berhasil.");
    }

    protected function ns01Id(): int
    {
        return (int) DB::table('branches')->where('code', 'NS01')->value('id');
    }

    protected function createBranch(string $code, string $name, bool $active = true): int
    {
        return (int) DB::table('branches')->insertGetId([
            'code' => $code,
            'name' => $name,
            'is_active' => $active,
            'created_at' => '2026-11-01 08:00:00',
            'updated_at' => '2026-11-01 08:00:00',
        ]);
    }

    /**
     * Akun dibuat langsung lewat query builder dengan timestamp lama yang tetap,
     * sehingga perubahan updated_at sekecil apa pun dapat terdeteksi.
     */
    protected function insertUser(string $role, ?int $branchId = null, ?string $email = null): int
    {
        static $sequence = 0;
        $sequence++;

        $row = [
            'name' => "Staf Uji {$sequence}",
            'email' => $email ?? "staf{$sequence}@contoh.test",
            'password' => self::SAMPLE_HASH,
            'role' => $role,
            'is_active' => true,
            'remember_token' => null,
            'created_at' => '2026-11-14 09:00:00',
            'updated_at' => '2026-11-14 09:30:00',
        ];

        if ($branchId !== null) {
            $row['branch_id'] = $branchId;
        }

        return (int) DB::table('users')->insertGetId($row);
    }

    /**
     * Seluruh kolom seluruh baris, untuk membuktikan tidak ada perubahan apa pun.
     *
     * @return list<array<string, mixed>>
     */
    protected function snapshot(string $table): array
    {
        return DB::table($table)->orderBy('id')->get()->map(fn ($row) => (array) $row)->all();
    }

    /**
     * Lima atribut yang wajib identik (OD-35) + created_at, per id akun.
     *
     * @return array<int, array<string, mixed>>
     */
    protected function preservedAttributes(): array
    {
        return DB::table('users')
            ->select(['id', 'email', 'password', 'role', 'is_active', 'updated_at', 'created_at'])
            ->orderBy('id')
            ->get()
            ->mapWithKeys(fn ($row) => [$row->id => (array) $row])
            ->all();
    }
}
