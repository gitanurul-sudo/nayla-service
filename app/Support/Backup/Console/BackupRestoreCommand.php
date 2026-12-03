<?php

namespace App\Support\Backup\Console;

use App\Support\Backup\BackupManager;
use App\Support\Backup\DatabaseDumper;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Throwable;

/**
 * Pulihkan backup ke database LAIN (uji restore) atau, darurat, ke database aplikasi (Slice 11B).
 * File privat diekstrak ke folder terpisah untuk dicek/dipindah manual; tidak menimpa storage.
 */
class BackupRestoreCommand extends Command
{
    protected $signature = 'nayla:backup-restore
        {file : Path file .nsbk}
        {--database= : Nama database tujuan (wajib, sebaiknya database kosong khusus uji)}
        {--files-to= : Folder tujuan file privat (default storage/app/restore/<waktu>)}
        {--overwrite-current : Izinkan menimpa database aplikasi yang sedang dipakai (darurat)}';

    protected $description = 'Pulihkan backup terenkripsi ke database tujuan';

    public function handle(BackupManager $backups, DatabaseDumper $dumper): int
    {
        $file = (string) $this->argument('file');
        $database = trim((string) $this->option('database'));
        $defaultConnection = (string) config('database.default');
        $current = (string) config("database.connections.{$defaultConnection}.database");

        if (! is_file($file)) {
            $this->error("File {$file} tidak ditemukan.");

            return self::FAILURE;
        }

        if ($database === '' || ! preg_match('/^[A-Za-z0-9_]+$/', $database)) {
            $this->error('Isi --database=nama_database (huruf, angka, garis bawah).');

            return self::FAILURE;
        }

        if ($database === $current) {
            if (! $this->option('overwrite-current')) {
                $this->error("Database {$database} sedang dipakai aplikasi. Pulihkan ke database lain dulu untuk dicek, atau pakai --overwrite-current saat darurat.");

                return self::FAILURE;
            }
            if (! $this->confirm("Semua data di {$database} akan DIGANTI isi backup. Lanjut?", false)) {
                $this->line('Dibatalkan.');

                return self::FAILURE;
            }
        }

        config(['database.connections.backup_restore' => array_merge(
            config("database.connections.{$defaultConnection}"),
            ['database' => $database],
        )]);
        DB::purge('backup_restore');

        $filesTo = (string) ($this->option('files-to') ?: storage_path('app/restore/'.now('Asia/Jakarta')->format('Ymd-His')));

        try {
            $summary = $backups->open($file, function (string $sql, string $files, array $manifest) use ($dumper, $filesTo) {
                $statements = $dumper->restore($sql, 'backup_restore');
                $copied = 0;
                if (is_dir($files)) {
                    File::ensureDirectoryExists($filesTo);
                    File::copyDirectory($files, $filesTo);
                    $copied = count(File::allFiles($filesTo));
                }

                return ['statements' => $statements, 'files' => $copied, 'created_at' => $manifest['created_at'], 'tables' => $manifest['tables']];
            });
        } catch (Throwable $e) {
            $this->error('Restore gagal: '.$e->getMessage());

            return self::FAILURE;
        } finally {
            DB::purge('backup_restore');
        }

        $this->info("Backup {$summary['created_at']} dipulihkan ke database {$database} ({$summary['statements']} perintah SQL).");
        $this->line("File privat ({$summary['files']}) diekstrak ke: {$filesTo}");

        return self::SUCCESS;
    }
}
