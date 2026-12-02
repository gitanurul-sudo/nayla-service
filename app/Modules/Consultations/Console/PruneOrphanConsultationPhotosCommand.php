<?php

namespace App\Modules\Consultations\Console;

use App\Modules\Consultations\Models\Consultation;
use App\Modules\Consultations\Services\ConsultationSubmissionService;
use App\Support\Branches\Branch;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;

/**
 * Jaring pengaman foto konsultasi yatim (follow-up; pasangan orders:prune-orphan-photos).
 *
 * File di `consultations/` pada disk privat yang berumur > 24 jam dan tidak dirujuk
 * consultations.photo_path dihapus. Query tanpa scope cabang: pembersihan teknis seluruh disk,
 * tidak menampilkan data apa pun. Output/log hanya jumlah.
 * Dijadwalkan harian 03:15 WIB di ConsultationsServiceProvider.
 */
class PruneOrphanConsultationPhotosCommand extends Command
{
    public const MIN_AGE_HOURS = 24;

    private const DIRECTORY = 'consultations';

    private const CHUNK = 500;

    protected $signature = 'consultations:prune-orphan-photos {--dry-run : Hanya melapor, tidak menghapus}';

    protected $description = 'Menghapus file foto konsultasi tanpa baris database yang berumur lebih dari 24 jam';

    public function handle(): int
    {
        $disk = Storage::disk(ConsultationSubmissionService::DISK);
        $cutoff = now()->subHours(self::MIN_AGE_HOURS)->getTimestamp();
        $dryRun = (bool) $this->option('dry-run');

        $old = array_values(array_filter(
            $disk->allFiles(self::DIRECTORY),
            fn (string $path) => $disk->lastModified($path) < $cutoff,
        ));

        $orphans = [];
        foreach (array_chunk($old, self::CHUNK) as $chunk) {
            // Sengaja SEMUA cabang termasuk nonaktif: foto konsultasi cabang nonaktif tetap dipakai
            // dan tidak boleh dianggap yatim. Hanya membaca kolom photo_path.
            $known = Consultation::query()->withoutGlobalScopes()
                ->whereIn('branch_id', Branch::query()->select('id'))
                ->whereIn('photo_path', $chunk)
                ->pluck('photo_path')->all();
            array_push($orphans, ...array_diff($chunk, $known));
        }

        if (! $dryRun && $orphans !== []) {
            $disk->delete($orphans);
        }

        $count = count($orphans);
        $this->info($dryRun
            ? "Ditemukan {$count} file foto konsultasi yatim (dry-run, tidak dihapus)."
            : "{$count} file foto konsultasi yatim dihapus.");

        Log::info('consultations:prune-orphan-photos', ['orphans' => $count, 'dry_run' => $dryRun]);

        return self::SUCCESS;
    }
}
