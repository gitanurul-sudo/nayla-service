<?php

namespace App\Support\Backup\Console;

use Illuminate\Console\Command;

/**
 * Buat BACKUP_KEY baru (Slice 11B, keputusan 4a). Ditampilkan sekali; TIDAK ditulis ke .env otomatis.
 */
class BackupKeyCommand extends Command
{
    protected $signature = 'nayla:backup-key';

    protected $description = 'Buat kunci enkripsi backup (BACKUP_KEY) baru';

    public function handle(): int
    {
        $this->warn('Simpan kunci ini di DUA tempat: .env server (BACKUP_KEY=...) dan password manager di luar server.');
        $this->warn('Tanpa kunci ini, backup TIDAK bisa dibuka. Mengganti kunci tidak membuka backup lama.');
        $this->newLine();
        $this->line('BACKUP_KEY=base64:'.base64_encode(random_bytes(32)));

        return self::SUCCESS;
    }
}
