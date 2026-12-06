<?php

namespace App\Modules\Reports\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Reports\Models\StoreClosing;
use App\Modules\Reports\Queries\DailyReport;
use App\Modules\Reports\Requests\CloseStoreRequest;
use App\Modules\Reports\Services\StoreClosingService;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;

/** Tutup Toko oleh Admin cabang (Slice 12C, 1a). Hanya hari ini (WIB). */
class StoreClosingController extends Controller
{
    public function show(DailyReport $report): View
    {
        $today = DailyReport::today();
        $versions = StoreClosing::query()->whereDate('business_date', $today->toDateString())
            ->with('closer:id,name')->orderByDesc('version')->get();
        $latest = $versions->first();

        return view('admin.tutup-toko', [
            'today' => $today,
            'summary' => $report->forDay($today),
            'latest' => $latest,
            'versions' => $versions,
            'lateCount' => $latest?->isClosed() ? $report->recordedAfter($today, $latest->closed_at->toImmutable()) : 0,
        ]);
    }

    public function store(CloseStoreRequest $request, StoreClosingService $closings): RedirectResponse
    {
        $data = $request->validated();
        $closing = $closings->close((int) $data['drawer_total'], (int) $data['opening_float'], $data['note'] ?? null, $data['reason'] ?? null, $request->user());

        $message = $closing->difference === 0
            ? 'Toko ditutup. Kas cocok. Laporan terkirim ke Owner.'
            : 'Toko ditutup dengan selisih kas. Laporan & catatan terkirim ke Owner.';

        return redirect()->route('admin.tutup-toko')->with('status', $message);
    }
}
