<?php

namespace App\Modules\Reports\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Orders\Queries\ActiveServiceCategories;
use App\Modules\Reports\Queries\FinanceReport;
use App\Modules\Reports\Queries\InventoryReport;
use App\Modules\Reports\Support\CsvExport;
use App\Modules\Reports\Support\ReportPeriod;
use App\Support\Audit\SecurityAudit;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Laporan keuangan dan inventori (SRS §5.6, §15, §16.13; FR-ADM-REP-01..07). Cabang login saja.
 * Ekspor = CSV + halaman cetak (PDF lewat browser), tanpa package (OD-25). Ekspor dicatat di audit.
 */
class ReportController extends Controller
{
    public const PER_PAGE = 20;

    public function index(Request $request, FinanceReport $finance, InventoryReport $inventory, ActiveServiceCategories $categories): View
    {
        $period = ReportPeriod::fromRequest($request);
        $rows = $finance->completedOrders($period);
        $scale = $finance->scale($period, $request->query('skala'));
        $metric = $request->query('grafik') === 'laba' ? 'profit' : 'cash';
        $page = max(1, (int) $request->query('page', 1));
        $inventoryRows = $inventory->rows();

        return view('admin.laporan', [
            'period' => $period,
            'summary' => $finance->summary($period, $rows),
            'previous' => $finance->summary($period->previous()),
            'scale' => $scale,
            'metric' => $metric,
            'series' => $finance->series($period, $scale, $rows),
            'byCategory' => $finance->byCategory($period, $categories->withInactive(), $rows),
            'transactions' => (new LengthAwarePaginator($rows->forPage($page, self::PER_PAGE)->values(), $rows->count(), self::PER_PAGE, $page, [
                'path' => $request->url(), 'pageName' => 'page', 'fragment' => 'transaksi',
            ]))->withQueryString(),
            'inventory' => $inventory->summary($inventoryRows),
            'lowStock' => $inventoryRows->where('low', true)->sortBy('available')->take(8)->values(),
        ]);
    }

    public function annual(Request $request, FinanceReport $finance): View
    {
        $thisYear = CarbonImmutable::now(ReportPeriod::timezone())->year;
        $year = (int) $request->query('tahun', $thisYear);
        $year = $year >= 2000 && $year <= $thisYear ? $year : $thisYear;

        return view('admin.laporan.tahunan', ['report' => $finance->annual($year), 'thisYear' => $thisYear]);
    }

    public function print(Request $request, FinanceReport $finance): View
    {
        $period = ReportPeriod::fromRequest($request);
        $rows = $finance->completedOrders($period);
        $this->audit($request, 'report.printed');

        return view('admin.laporan.cetak', [
            'period' => $period,
            'summary' => $finance->summary($period, $rows),
            'rows' => $rows,
            'branch' => $request->user()->branch?->name,
            'printedAt' => CarbonImmutable::now(ReportPeriod::timezone()),
        ]);
    }

    public function export(Request $request, FinanceReport $finance): StreamedResponse
    {
        $period = ReportPeriod::fromRequest($request);
        $suffix = $period->from->format('Ymd').'-'.$period->to->format('Ymd');
        $this->audit($request, 'report.exported');

        if ($request->query('jenis') === 'kas') {
            return CsvExport::download("kas-{$suffix}.csv",
                ['Tanggal bayar', 'Nomor nota', 'Jenis', 'Metode', 'Jumlah (Rp)', 'Catatan'],
                $finance->cashTransactions($period)->map(fn (array $t) => [
                    $t['paid_at']->format('Y-m-d H:i'), $t['order_number'], $t['type'], $t['method'], $t['amount'], $t['note'],
                ]));
        }

        return CsvExport::download("laba-kotor-{$suffix}.csv",
            ['Tanggal selesai', 'Nomor nota', 'Pelanggan', 'Perangkat', 'Kategori', 'Garansi', 'Harga servis (Rp)', 'Modal sparepart (Rp)', 'Laba kotor (Rp)', 'Modal belum lengkap'],
            $finance->completedOrders($period)->reverse()->map(fn (array $r) => [
                $r['completed_at']->setTimezone(ReportPeriod::timezone())->format('Y-m-d H:i'),
                $r['order']->order_number,
                $r['order']->customer?->name,
                trim($r['order']->device_brand.' '.$r['order']->device_model),
                $r['order']->serviceCategory?->name,
                $r['order']->warranty_of_order_id ? 'Ya' : 'Tidak',
                $r['revenue'], $r['cost'], $r['profit'],
                $r['cost_unknown'] ? 'Ya' : 'Tidak',
            ]));
    }

    public function exportInventory(Request $request, InventoryReport $inventory): StreamedResponse
    {
        $this->audit($request, 'report.inventory_exported');

        return CsvExport::download('inventori-'.CarbonImmutable::now(ReportPeriod::timezone())->format('Ymd').'.csv',
            ['Sparepart', 'SKU', 'Kategori', 'Stok tersedia', 'Stok rusak', 'Stok minimum', 'Harga modal terakhir (Rp)', 'Nilai stok (Rp)', 'Menipis'],
            $inventory->rows()->map(fn (array $r) => [
                $r['name'], $r['sku'], $r['category'], $r['available'], $r['damaged'], $r['min_stock'], $r['last_cost'], $r['value'], $r['low'] ? 'Ya' : 'Tidak',
            ]));
    }

    private function audit(Request $request, string $action): void
    {
        $branchId = (int) $request->user()->branch_id;
        app(SecurityAudit::class)->record($action, 'report', $branchId, $branchId, $request->user());
    }
}
