<?php

namespace App\Modules\Reports\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Reports\Models\StoreClosing;
use App\Modules\Reports\Queries\DailyReport;
use App\Modules\Reports\ReportsServiceProvider;
use App\Modules\Reports\Support\ReportPeriod;
use App\Support\Branches\Branch;
use App\Support\Branches\OwnerBranchContext;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;

/**
 * Laporan harian semua toko untuk Owner (Slice 12C). Tiap toko dihitung di OwnerBranchContext
 * (baca saja, scope cabang tetap berlaku). Angka = data terkini; catatan tutup toko = snapshot.
 */
class OwnerDailyReportController extends Controller
{
    public function index(Request $request, OwnerBranchContext $owner, DailyReport $report): View
    {
        $today = DailyReport::today();
        $date = $this->date($request->query('tanggal')) ?? $today;
        if ($date->gt($today)) {
            $date = $today;
        }
        $deadlinePassed = $date->lt($today)
            || CarbonImmutable::now(ReportPeriod::timezone())->format('H:i') >= ReportsServiceProvider::MARK_UNCLOSED_AT;

        $branches = Branch::query()->orderBy('code')->get(['id', 'code', 'name', 'is_active']);
        $stores = $branches->map(fn (Branch $branch) => $owner->run($branch, function () use ($branch, $date, $report, $deadlinePassed) {
            $versions = StoreClosing::query()->whereDate('business_date', $date->toDateString())
                ->with('closer:id,name')->orderByDesc('version')->get();
            $latest = $versions->first();
            $figures = $report->forDay($date);

            if (! $branch->is_active && $latest === null && $figures['received'] === 0 && $figures['income_total'] === 0) {
                return null; // toko nonaktif tanpa aktivitas tidak ditampilkan
            }

            return [
                'branch' => $branch,
                'figures' => $figures,
                'latest' => $latest,
                'versions' => $versions,
                'state' => $latest?->isClosed() ? 'ditutup' : ($latest !== null || $deadlinePassed ? 'tidak_ditutup' : 'belum'),
                'late' => $latest?->isClosed() ? $report->recordedAfter($date, $latest->closed_at->toImmutable()) : 0,
            ];
        }))->filter()->values();

        return view('owner.laporan-harian', [
            'date' => $date,
            'today' => $today,
            'stores' => $stores,
        ]);
    }

    private function date(mixed $value): ?CarbonImmutable
    {
        if (! is_string($value) || ! preg_match('/^\d{4}-\d{2}-\d{2}$/', $value)) {
            return null;
        }

        try {
            return CarbonImmutable::createFromFormat('Y-m-d', $value, ReportPeriod::timezone())?->startOfDay();
        } catch (\Throwable) {
            return null;
        }
    }
}
