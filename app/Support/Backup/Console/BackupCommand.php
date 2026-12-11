<?php

namespace App\Support\Backup\Console;

use App\Support\Backup\BackupManager;
use App\Support\Backup\OffsiteBackup;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Backup harian terenkripsi + retensi 30 harian / 12 bulanan (Slice 11B; SRS §16.14).
 *
 * Bila salinan luar server aktif (OD-27): kirim ke R2, retensi penuh berlaku di sana, dan di server
 * cukup beberapa backup terakhir. Bila kirim gagal, backup lokal tetap disimpan dengan retensi penuh
 * dan perintah berakhir gagal supaya kelihatan di log.
 */
class BackupCommand extends Command
{
    protected $signature = 'nayla:backup {--no-prune : Jangan hapus backup lama}';

    protected $description = 'Backup database + file privat (terenkripsi BACKUP_KEY), lalu pangkas backup lama';

    public function handle(BackupManager $backups, OffsiteBackup $offsite): int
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

        $copied = null;
        if ($offsite->enabled()) {
            try {
                $remote = $offsite->upload($result['path']);
                $copied = true;
                Log::info('backup.offsite_copied', ['file' => $remote]);
                $this->info('Salinan luar server: '.$remote);
            } catch (Throwable $e) {
                $copied = false;
                Log::error('backup.offsite_failed', ['file' => basename($result['path']), 'error' => $e->getMessage()]);
                $this->error('Kirim backup ke luar server gagal: '.$e->getMessage());
            }
        }

        if (! $this->option('no-prune')) {
            $deleted = $copied === true
                ? $backups->prune((int) config('backup.keep_local_with_offsite'), 0)
                : $backups->prune();
            if ($deleted !== []) {
                $this->line('Backup lama dihapus: '.implode(', ', $deleted));
            }

            if ($copied === true) {
                try {
                    $remoteDeleted = $offsite->prune();
                    if ($remoteDeleted !== []) {
                        $this->line('Salinan lama di luar server dihapus: '.implode(', ', $remoteDeleted));
                    }
                } catch (Throwable $e) {
                    Log::warning('backup.offsite_prune_failed', ['error' => $e->getMessage()]);
                    $this->warn('Pangkas salinan luar server gagal: '.$e->getMessage());
                }
            }
        }

        return $copied === false ? self::FAILURE : self::SUCCESS;
    }
}
