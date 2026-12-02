<?php

namespace App\Modules\Orders\Console;

use App\Modules\Orders\Models\OrderPhoto;
use App\Modules\Orders\Services\OrderPhotoStorage;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;

/**
 * Jaring pengaman foto yatim (spec §4.3, T4; AC-44).
 *
 * File di `orders/` pada disk privat yang berumur > 24 jam dan TIDAK punya baris
 * order_photos dihapus. Terjadi bila proses mati di tengah penyimpanan (cleanup
 * di catch tidak sempat jalan). Batas 24 jam mencegah balapan dengan unggahan
 * yang transaksinya belum commit.
 *
 * - --dry-run: hanya melapor jumlah, tidak menghapus.
 * - Output/log hanya jumlah; tanpa path (path memuat id pesanan) dan tanpa data pelanggan.
 * - Dijadwalkan harian 03:00 WIB di OrdersServiceProvider (T4). Butuh cron
 *   `php artisan schedule:run` tiap menit di server (OD-27).
 */
class PruneOrphanPhotosCommand extends Command
{
    public const MIN_AGE_HOURS = 24;

    private const DIRECTORY = 'orders';

    private const CHUNK = 500;

    protected $signature = 'orders:prune-orphan-photos {--dry-run : Hanya melapor, tidak menghapus}';

    protected $description = 'Menghapus file foto pesanan tanpa baris database yang berumur lebih dari 24 jam';

    public function handle(): int
    {
        $disk = Storage::disk(OrderPhotoStorage::DISK);
        $cutoff = now()->subHours(self::MIN_AGE_HOURS)->getTimestamp();
        $dryRun = (bool) $this->option('dry-run');

        $old = array_values(array_filter(
            $disk->allFiles(self::DIRECTORY),
            fn (string $path) => $disk->lastModified($path) < $cutoff,
        ));

        $orphans = [];
        foreach (array_chunk($old, self::CHUNK) as $chunk) {
            $known = OrderPhoto::query()->whereIn('path', $chunk)->pluck('path')->all();
            array_push($orphans, ...array_diff($chunk, $known));
        }

        if (! $dryRun && $orphans !== []) {
            $disk->delete($orphans);
        }

        $count = count($orphans);
        $this->info($dryRun
            ? "Ditemukan {$count} file foto yatim (dry-run, tidak dihapus)."
            : "{$count} file foto yatim dihapus.");

        Log::info('orders:prune-orphan-photos', ['orphans' => $count, 'dry_run' => $dryRun]);

        return self::SUCCESS;
    }
}
