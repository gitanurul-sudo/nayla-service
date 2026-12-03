<?php

namespace Tests\Concerns;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Untuk test yang WAJIB commit data (proses paralel, backup/restore) sehingga tidak bisa memakai
 * RefreshDatabase (Slice 11B). Sebelum test: pastikan database bersih; setelah test: kosongkan semua
 * tabel lalu kembalikan data bawaan migration, agar test lain tetap mulai dari keadaan bersih.
 */
trait CommitsToTestDatabase
{
    /** Tabel yang berisi data bawaan migration. */
    private array $seededTables = ['branches', 'spare_part_categories'];

    /** @var array<string, list<array<string, mixed>>> */
    private array $seededRows = [];

    protected function setUpCommittedDatabase(): void
    {
        if (! Schema::hasTable('migrations') || $this->hasLeftoverRows()) {
            $this->artisan('migrate:fresh');
        }

        foreach ($this->seededTables as $table) {
            $this->seededRows[$table] = DB::table($table)->get()->map(fn ($row) => (array) $row)->all();
        }

        $this->beforeApplicationDestroyed(fn () => $this->resetCommittedDatabase());
    }

    private function hasLeftoverRows(): bool
    {
        foreach ($this->dataTables() as $table) {
            if (! in_array($table, $this->seededTables, true) && DB::table($table)->exists()) {
                return true;
            }
        }

        return false;
    }

    private function resetCommittedDatabase(): void
    {
        Schema::withoutForeignKeyConstraints(function () {
            foreach ($this->dataTables() as $table) {
                DB::table($table)->truncate();
            }
            foreach ($this->seededRows as $table => $rows) {
                foreach (array_chunk($rows, 100) as $chunk) {
                    DB::table($table)->insert($chunk);
                }
            }
        });
    }

    /** @return list<string> */
    private function dataTables(): array
    {
        return array_values(array_filter(
            array_map(fn ($t) => is_array($t) ? $t['name'] : (string) $t, Schema::getTables()),
            fn (string $table) => $table !== 'migrations'
        ));
    }
}
