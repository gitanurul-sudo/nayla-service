<?php

namespace App\Support\Branches\Console;

use App\Support\Audit\SecurityAudit;
use App\Support\Branches\Branch;
use App\Support\Branches\Contracts\BranchLifecycleCheck;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * Aktivasi / nonaktif cabang (Slice 9B, keputusan 4a; OD-04). Aktivasi dari web menyusul role Owner.
 *
 * Aktifkan: alamat wajib terisi (tampil di pilihan toko konsultasi) + syarat modul (mis. Admin aktif).
 * Nonaktifkan: NS01 tidak boleh; ditolak bila syarat modul gagal (mis. pesanan masih berjalan,
 * transfer stok dalam perjalanan) dan bila tidak ada cabang aktif lain.
 * Perubahan dicatat di Audit Log (tanpa pelaku web: actor null).
 */
class ActivateBranchCommand extends Command
{
    protected $signature = 'nayla:branch-activate
        {code : Kode cabang (mis. NS02)}
        {--deactivate : Nonaktifkan cabang}';

    protected $description = 'Mengaktifkan (atau --deactivate menonaktifkan) cabang';

    public function handle(SecurityAudit $audit): int
    {
        $code = strtoupper(trim((string) $this->argument('code')));
        $deactivate = (bool) $this->option('deactivate');

        $result = DB::transaction(function () use ($code, $deactivate, $audit) {
            $branch = Branch::query()->where('code', $code)->lockForUpdate()->first();
            if ($branch === null) {
                return ["Cabang {$code} tidak ditemukan."];
            }
            if ($branch->is_active !== $deactivate) {
                return $deactivate ? "Cabang {$code} sudah nonaktif." : "Cabang {$code} sudah aktif.";
            }

            $reasons = $deactivate ? $this->deactivationReasons($branch) : $this->activationReasons($branch);
            if ($reasons !== []) {
                return $reasons;
            }

            $branch->forceFill(['is_active' => ! $deactivate])->save();
            $audit->record($deactivate ? 'branch.deactivated' : 'branch.activated', 'branch', (int) $branch->id, (int) $branch->id, null);

            return null;
        });

        if (is_string($result)) {
            $this->warn($result);

            return self::SUCCESS;
        }

        if (is_array($result)) {
            $this->error($deactivate ? "Cabang {$code} tidak bisa dinonaktifkan:" : "Cabang {$code} tidak bisa diaktifkan:");
            foreach ($result as $reason) {
                $this->line(" - {$reason}");
            }

            return self::FAILURE;
        }

        $this->info($deactivate
            ? "Cabang {$code} dinonaktifkan. Staf cabang ini tidak bisa masuk; toko hilang dari pilihan konsultasi."
            : "Cabang {$code} aktif. Toko tampil di pilihan konsultasi; Admin cabang bisa mulai bekerja.");

        return self::SUCCESS;
    }

    /** @return list<string> */
    private function activationReasons(Branch $branch): array
    {
        $reasons = trim((string) $branch->address) === ''
            ? ["Alamat toko belum diisi (php artisan nayla:branch-address {$branch->code} \"...\")."]
            : [];

        foreach ($this->checks() as $check) {
            array_push($reasons, ...$check->blockActivation($branch));
        }

        return $reasons;
    }

    /** @return list<string> */
    private function deactivationReasons(Branch $branch): array
    {
        if ($branch->code === 'NS01') {
            return ['NS01 adalah cabang utama dan tidak boleh dinonaktifkan.'];
        }

        $reasons = [];
        foreach ($this->checks() as $check) {
            array_push($reasons, ...$check->blockDeactivation($branch));
        }

        return $reasons;
    }

    /** @return iterable<BranchLifecycleCheck> */
    private function checks(): iterable
    {
        return $this->laravel->tagged(BranchLifecycleCheck::TAG);
    }
}
