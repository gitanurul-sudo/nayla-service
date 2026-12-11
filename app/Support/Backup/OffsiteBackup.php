<?php

namespace App\Support\Backup;

use Illuminate\Contracts\Filesystem\Filesystem;
use Illuminate\Support\Facades\Storage;
use RuntimeException;

/**
 * Salinan backup di luar server (OD-27; Cloudflare R2 lewat disk S3 'offsite').
 *
 * File .nsbk sudah terenkripsi BACKUP_KEY sebelum dikirim, jadi penyimpan luar tidak bisa membaca
 * isinya. Upload memakai stream agar backup besar tidak dimuat ke memori (hosting RAM terbatas).
 */
final class OffsiteBackup
{
    public function enabled(): bool
    {
        return trim((string) config('backup.offsite_disk')) !== '';
    }

    public function upload(string $path): string
    {
        $remote = $this->folder().'/'.basename($path);
        $stream = fopen($path, 'rb');
        if ($stream === false) {
            throw new RuntimeException('Tidak bisa membaca file backup.');
        }

        try {
            $this->disk()->writeStream($remote, $stream);
        } finally {
            if (is_resource($stream)) {
                fclose($stream);
            }
        }

        if ($this->disk()->size($remote) !== filesize($path)) {
            throw new RuntimeException('Ukuran salinan luar server tidak sama dengan file backup.');
        }

        return $remote;
    }

    /**
     * Retensi luar server: 30 harian + 12 bulanan (config backup.keep_*).
     *
     * @return list<string> nama file yang dihapus
     */
    public function prune(): array
    {
        $backups = BackupManager::sortByStamp(array_map('basename', $this->disk()->files($this->folder())));
        $keep = BackupManager::keep($backups, (int) config('backup.keep_daily'), (int) config('backup.keep_monthly'));

        $deleted = [];
        foreach (array_keys($backups) as $name) {
            if (! in_array($name, $keep, true)) {
                $this->disk()->delete($this->folder().'/'.$name);
                $deleted[] = $name;
            }
        }

        return $deleted;
    }

    private function disk(): Filesystem
    {
        return Storage::disk((string) config('backup.offsite_disk'));
    }

    private function folder(): string
    {
        return trim((string) config('backup.offsite_folder'), '/');
    }
}
