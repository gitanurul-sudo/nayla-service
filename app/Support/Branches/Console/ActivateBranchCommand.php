<?php

namespace App\Support\Branches\Console;

use App\Support\Branches\Branch;
use App\Support\Branches\BranchActivation;
use Illuminate\Console\Command;

/**
 * Aktivasi / nonaktif cabang dari CLI (Slice 9B, keputusan 4a). Aturan di BranchActivation, sama
 * dengan tombol di halaman Owner (Slice 10B). Audit Log tanpa pelaku web (actor null).
 */
class ActivateBranchCommand extends Command
{
    protected $signature = 'nayla:branch-activate
        {code : Kode cabang (mis. NS02)}
        {--deactivate : Nonaktifkan cabang}';

    protected $description = 'Mengaktifkan (atau --deactivate menonaktifkan) cabang';

    public function handle(BranchActivation $activation): int
    {
        $code = strtoupper(trim((string) $this->argument('code')));
        $deactivate = (bool) $this->option('deactivate');

        $branch = Branch::query()->where('code', $code)->first();
        if ($branch === null) {
            $this->error("Cabang {$code} tidak ditemukan.");

            return self::FAILURE;
        }

        $result = $activation->set($branch, ! $deactivate, null);

        if ($result['status'] === 'unchanged') {
            $this->warn($deactivate ? "Cabang {$code} sudah nonaktif." : "Cabang {$code} sudah aktif.");

            return self::SUCCESS;
        }

        if ($result['status'] === 'blocked') {
            $this->error($deactivate ? "Cabang {$code} tidak bisa dinonaktifkan:" : "Cabang {$code} tidak bisa diaktifkan:");
            foreach ($result['reasons'] as $reason) {
                $this->line(" - {$reason}");
            }
            if (! $deactivate && trim((string) $branch->address) === '') {
                $this->line("   (isi dengan: php artisan nayla:branch-address {$code} \"...\")");
            }

            return self::FAILURE;
        }

        $this->info($deactivate
            ? "Cabang {$code} dinonaktifkan. Staf cabang ini tidak bisa masuk; toko hilang dari pilihan konsultasi."
            : "Cabang {$code} aktif. Toko tampil di pilihan konsultasi; Admin cabang bisa mulai bekerja.");

        return self::SUCCESS;
    }
}
