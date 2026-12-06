<?php

namespace App\Modules\Reports\Services;

use App\Modules\Reports\Models\StoreClosing;
use App\Modules\Reports\Notifications\StoreClosingNotification;
use App\Modules\Reports\Queries\DailyReport;
use App\Modules\Users\Enums\Role;
use App\Modules\Users\Models\User;
use App\Support\Audit\SecurityAudit;
use App\Support\Branches\Branch;
use App\Support\Branches\TrustedBranchResolver;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Validation\ValidationException;

/**
 * Tutup toko harian (Slice 12C). Cabang selalu dari konteks tepercaya.
 *
 * - close(): Admin, hari ini (WIB). Selisih ≠ 0 → catatan wajib (3a). Sudah ditutup → tutup ulang
 *   wajib alasan; versi lama tetap (4a).
 * - markNotClosed(): proses terjadwal 23:00 WIB (SystemBranchContext) untuk cabang yang belum
 *   ditutup hari itu (5a). Kas tidak dihitung.
 * - Setiap versi baru → notifikasi ke akun Owner aktif (6a).
 */
final class StoreClosingService
{
    public function __construct(
        private readonly DailyReport $report,
        private readonly TrustedBranchResolver $branches,
        private readonly SecurityAudit $audit,
    ) {}

    public function latest(CarbonImmutable $date): ?StoreClosing
    {
        return StoreClosing::query()->whereDate('business_date', $date->toDateString())
            ->orderByDesc('version')->first();
    }

    public function close(int $drawerTotal, int $openingFloat, ?string $note, ?string $reason, User $admin): StoreClosing
    {
        $date = DailyReport::today();
        $branchId = $this->branches->forWrite();

        $closing = DB::transaction(function () use ($date, $drawerTotal, $openingFloat, $note, $reason, $admin) {
            $previous = $this->lockLatest($date);
            if ($previous?->isClosed() && $reason === null) {
                throw ValidationException::withMessages(['reason' => 'Toko sudah ditutup hari ini. Isi alasan untuk tutup ulang.']);
            }

            $summary = $this->report->forDay($date);
            $difference = ($drawerTotal - $openingFloat) - $summary['expected_cash'];
            if ($difference !== 0 && $note === null) {
                throw ValidationException::withMessages(['note' => 'Ada selisih kas. Tulis catatan penyebabnya.']);
            }

            return StoreClosing::query()->create([
                'business_date' => $date->toDateString(),
                'version' => ($previous->version ?? 0) + 1,
                'status' => StoreClosing::CLOSED,
                'drawer_total' => $drawerTotal,
                'opening_float' => $openingFloat,
                'expected_cash' => $summary['expected_cash'],
                'difference' => $difference,
                'note' => $note,
                'reason' => $previous !== null ? $reason : null,
                'summary' => $summary,
                'closed_by' => $admin->getKey(),
                'closed_at' => now(),
            ]);
        });

        $this->audit->record($closing->version > 1 ? 'store.reclosed' : 'store.closed', 'store_closing', (int) $closing->getKey(), $branchId, $admin);
        $this->notifyOwners($closing);

        return $closing;
    }

    /** Dipanggil di dalam SystemBranchContext::run() untuk satu cabang. Null bila sudah ada catatan. */
    public function markNotClosed(CarbonImmutable $date): ?StoreClosing
    {
        $closing = DB::transaction(function () use ($date) {
            if ($this->lockLatest($date) !== null) {
                return null;
            }

            $summary = $this->report->forDay($date);

            return StoreClosing::query()->create([
                'business_date' => $date->toDateString(),
                'version' => 1,
                'status' => StoreClosing::NOT_CLOSED,
                'expected_cash' => $summary['expected_cash'],
                'summary' => $summary,
                'closed_at' => now(),
            ]);
        });

        if ($closing !== null) {
            $this->notifyOwners($closing);
        }

        return $closing;
    }

    private function lockLatest(CarbonImmutable $date): ?StoreClosing
    {
        return StoreClosing::query()->whereDate('business_date', $date->toDateString())
            ->orderByDesc('version')->lockForUpdate()->first();
    }

    private function notifyOwners(StoreClosing $closing): void
    {
        $branch = Branch::query()->find($closing->branch_id, ['id', 'code', 'name']);
        $owners = User::query()->where('role', Role::Owner->value)->where('is_active', true)->get();

        if ($branch !== null && $owners->isNotEmpty()) {
            Notification::send($owners, new StoreClosingNotification($closing, $branch));
        }
    }
}
