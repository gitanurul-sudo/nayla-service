<?php

namespace App\Support\MasterData\Console;

use App\Support\MasterData\MasterDataTransfer;
use Illuminate\Console\Command;
use Throwable;

/**
 * Simpan data master (katalog) ke file JSON untuk dibawa ke server baru. Tanpa akun, pelanggan,
 * pesanan, stok, atau supplier.
 */
class MasterExportCommand extends Command
{
    protected $signature = 'nayla:master-export {file? : Path file tujuan (default storage/app/master-data-<tanggal>.json)}';

    protected $description = 'Ekspor data master (cabang, kategori, model HP, sparepart + harga) ke file';

    public function handle(MasterDataTransfer $transfer): int
    {
        $file = (string) ($this->argument('file') ?: storage_path('app/master-data-'.now('Asia/Jakarta')->format('Ymd-His').'.json'));

        try {
            $counts = $transfer->export($file);
        } catch (Throwable $e) {
            $this->error('Ekspor gagal: '.$e->getMessage());

            return self::FAILURE;
        }

        $this->info('Data master disimpan: '.$file);
        $this->table(['Bagian', 'Baris'], collect($counts)->map(fn ($n, $table) => [$table, $n])->values()->all());

        return self::SUCCESS;
    }
}
