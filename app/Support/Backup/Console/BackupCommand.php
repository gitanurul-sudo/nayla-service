<?php

namespace App\Support\Backup\Console;

use App\Support\Backup\BackupManager;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Backup harian terenkripsi + retensi 30 harian / 12 bulanan (Slice 11B; SRS §16.14).
 */
class BackupCommand extends Command
{
    protected $signature = 'nayla:backup {--no-prune : Jangan hapus backup lama}';

    protected $description = 'Backup database + file privat (terenkripsi BACKUP_KEY), lalu pangkas backup lama';

    public function handle(BackupManager $backups): int
    {
        try {
            $result = $backups->create();
        } catch (Throwable $e) {
            Log::error('backup.failed', ['error' => $e->getMessage()]);
            $this->error('Backup gagal: '.$e->getMessage());

            return self::FAILURE;
        }

        Log::info('backup.created', ['file' => basename($result['path']), 'size' => $result['size']]);
        $this->info(sprintf('Backup dibuat: %s (%s KB; %d tabel, %d baris, %d file).',
            $result['path'], number_format($result['size'] / 1024, 0, ',', '.'), $result['tables'], $result['rows'], $result['files']));

        if (! $this->option('no-prune')) {
            $deleted = $backups->prune();
            if ($deleted !== []) {
                $this->line('Backup lama dihapus: '.implode(', ', $deleted));
            }
        }

        return self::SUCCESS;
    }
}
