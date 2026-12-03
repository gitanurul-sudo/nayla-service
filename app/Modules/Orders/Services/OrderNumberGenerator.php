<?php

namespace App\Modules\Orders\Services;

use App\Modules\Orders\Models\OrderNumberSequence;
use App\Support\Branches\Branch;
use App\Support\Branches\TrustedBranchResolver;
use Carbon\CarbonInterface;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use LogicException;

/**
 * Nomor nota `{kode}-{YYMM}-{0001}` (D1, G13, G2; spec 3.2 §4.2).
 *
 * - Cabang dari konteks tepercaya (TrustedBranchResolver), bukan parameter.
 * - Wajib dipanggil di dalam transaksi penerimaan: baris urutan dikunci
 *   lockForUpdate sampai commit, jadi simpan bersamaan tidak dapat nomor sama.
 * - Periode YYMM menurut config('orders.number_timezone') (G2).
 * - Reset tiap bulan; > 9999 → digit bertambah (G13); nomor tidak dipakai ulang.
 */
class OrderNumberGenerator
{
    public function __construct(private readonly TrustedBranchResolver $branches) {}

    public function next(?CarbonInterface $at = null): string
    {
        if (DB::transactionLevel() === 0) {
            throw new LogicException('Nomor nota hanya boleh dibuat di dalam transaksi penerimaan.');
        }

        $period = $this->period($at ?? Carbon::now());

        // Slice 11B: kunci baris cabang (selalu ada) lebih dulu sebagai antrean per cabang. Tanpa ini,
        // nota pertama periode baru yang disimpan bersamaan saling menunggu di gap lock lalu deadlock.
        $code = Branch::query()->whereKey($this->branches->forWrite())->lockForUpdate()->firstOrFail()->code;

        $sequence = $this->lockSequence($period);

        $sequence->last_number++;
        $sequence->save();

        return sprintf('%s-%s-%s', $code, $period, str_pad((string) $sequence->last_number, 4, '0', STR_PAD_LEFT));
    }

    public function period(CarbonInterface $at): string
    {
        return $at->copy()->setTimezone(config('orders.number_timezone'))->format('ym');
    }

    private function lockSequence(string $period): OrderNumberSequence
    {
        $existing = OrderNumberSequence::query()->where('period', $period)->lockForUpdate()->first();

        if ($existing !== null) {
            return $existing;
        }

        try {
            return OrderNumberSequence::query()->create(['period' => $period]);
        } catch (UniqueConstraintViolationException) {
            // Transaksi lain membuat baris periode ini lebih dulu: baca ulang dengan lock.
            return OrderNumberSequence::query()->where('period', $period)->lockForUpdate()->firstOrFail();
        }
    }
}
