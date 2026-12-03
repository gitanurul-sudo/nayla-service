<?php

namespace App\Modules\Consultations\Services;

use App\Modules\Consultations\Models\ConsultationNumberSequence;
use App\Support\Branches\Branch;
use App\Support\Branches\TrustedBranchResolver;
use Carbon\CarbonInterface;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use LogicException;

/**
 * Kode konsultasi `KS-{kode cabang}-{YYMM}-{0001}` (OD-19).
 *
 * - Dipanggil dari proses publik (guest): baca urutan lewat forPublicBranch();
 *   tulis memakai PublicBranchContext lewat BelongsToBranch.
 * - Wajib di dalam transaksi; baris urutan dikunci lockForUpdate.
 * - Reset tiap bulan; > 9999 → digit bertambah; kode tidak dipakai ulang.
 */
class ConsultationNumberGenerator
{
    public function __construct(private readonly TrustedBranchResolver $branches) {}

    public function next(?CarbonInterface $at = null): string
    {
        if (DB::transactionLevel() === 0) {
            throw new LogicException('Kode konsultasi hanya boleh dibuat di dalam transaksi.');
        }

        $period = ($at ?? Carbon::now())->copy()->setTimezone(config('consultations.timezone'))->format('ym');
        // Slice 11B: kunci baris cabang dulu (antrean per cabang) agar kode pertama periode baru yang
        // dibuat bersamaan tidak deadlock di gap lock (lihat OrderNumberGenerator).
        $code = Branch::query()->whereKey($this->branches->forWrite())->lockForUpdate()->firstOrFail()->code;

        $sequence = $this->lockSequence($period);

        $sequence->last_number++;
        $sequence->save();

        return sprintf('KS-%s-%s-%s', $code, $period, str_pad((string) $sequence->last_number, 4, '0', STR_PAD_LEFT));
    }

    private function lockSequence(string $period): ConsultationNumberSequence
    {
        $existing = ConsultationNumberSequence::query()->forPublicBranch()->where('period', $period)->lockForUpdate()->first();

        if ($existing !== null) {
            return $existing;
        }

        try {
            return ConsultationNumberSequence::query()->create(['period' => $period]);
        } catch (UniqueConstraintViolationException) {
            return ConsultationNumberSequence::query()->forPublicBranch()->where('period', $period)->lockForUpdate()->firstOrFail();
        }
    }
}
