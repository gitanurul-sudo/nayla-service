<?php

namespace App\Support\MasterData\Console;

use App\Support\MasterData\MasterDataTransfer;
use Illuminate\Console\Command;
use Throwable;

/**
 * Masukkan file data master ke server BARU (belum ada pesanan, pelanggan, sparepart, stok).
 */
class MasterImportCommand extends Command
{
    protected $signature = 'nayla:master-import
        {file : Path file dari nayla:master-export}
        {--force : Lewati konfirmasi}';

    protected $description = 'Impor data master ke database baru (kategori bawaan diganti isi file)';

    public function handle(MasterDataTransfer $transfer): int
    {
        try {
            $tables = $transfer->read((string) $this->argument('file'));
        } catch (Throwable $e) {
            $this->error($e->getMessage());

            return self::FAILURE;
        }

        $blocking = $transfer->blockingTables();
        if ($blocking !== []) {
            $this->error('Database ini sudah dipakai (berisi: '.implode(', ', $blocking).'). Import data master hanya untuk server baru.');

            return self::FAILURE;
        }

        $this->table(['Bagian', 'Baris di file'], collect($tables)->map(fn ($rows, $table) => [$table, count($rows)])->values()->all());
        $this->line('Kategori layanan & sparepart bawaan akan DIGANTI isi file. Cabang baru masuk NONAKTIF.');

        if (! $this->option('force') && ! $this->confirm('Lanjut impor ke database '.config('database.connections.'.config('database.default').'.database').'?', false)) {
            $this->line('Dibatalkan.');

            return self::FAILURE;
        }

        try {
            $result = $transfer->import($tables);
        } catch (Throwable $e) {
            $this->error('Impor gagal, tidak ada yang berubah: '.$e->getMessage());

            return self::FAILURE;
        }

        $this->info('Data master masuk.');
        $this->line('Cabang ditambah (nonaktif): '.($result['branches_added'] === [] ? '-' : implode(', ', $result['branches_added'])));
        $this->line('Cabang sudah ada (tidak diubah): '.($result['branches_kept'] === [] ? '-' : implode(', ', $result['branches_kept'])));
        $this->table(['Bagian', 'Baris masuk'], collect($result['counts'])->map(fn ($n, $table) => [$table, $n])->values()->all());

        return self::SUCCESS;
    }
}
