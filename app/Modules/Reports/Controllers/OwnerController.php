<?php

namespace App\Modules\Reports\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Orders\Models\Order;
use App\Modules\Reports\Queries\OwnerOverview;
use App\Modules\Reports\Support\CsvExport;
use App\Modules\Reports\Support\ReportPeriod;
use App\Modules\Users\Models\User;
use App\Support\Audit\AuditActions;
use App\Support\Audit\AuditLog;
use App\Support\Audit\SecurityAudit;
use App\Support\Branches\Branch;
use App\Support\Branches\OwnerBranchContext;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Halaman Owner (Slice 10A; keputusan 1a 2a 3a). Baca saja, semua cabang: ringkasan per cabang +
 * gabungan, ekspor CSV, dan Audit Log semua cabang. Owner tidak mengerjakan pesanan.
 */
class OwnerController extends Controller
{
    public const AUDIT_PER_PAGE = 50;

    public function dashboard(Request $request, OwnerOverview $overview): View
    {
        $period = ReportPeriod::fromRequest($request);

        return view('owner.dashboard', ['period' => $period] + $overview->summary($period));
    }

    public function export(Request $request, OwnerOverview $overview): StreamedResponse
    {
        $period = ReportPeriod::fromRequest($request);
        $summary = $overview->summary($period);
        app(SecurityAudit::class)->record('report.exported', 'report', 0, null, $request->user());

        $line = fn (string $code, string $name, array $r) => [
            $code, $name, $r['received'], $r['completed'], $r['active'], $r['ready'],
            $r['cash'], $r['revenue'], $r['cost'], $r['profit'], $r['stock_value'],
        ];
        $rows = array_map(fn (array $r) => $line($r['branch']->code, $r['branch']->name, $r), $summary['rows']);
        $rows[] = $line('TOTAL', 'Semua cabang', $summary['total']);

        return CsvExport::download('ringkasan-cabang-'.$period->from->format('Ymd').'-'.$period->to->format('Ymd').'.csv',
            ['Kode', 'Cabang', 'Pesanan masuk', 'Selesai', 'Dalam proses', 'Siap diambil', 'Kas masuk bersih (Rp)', 'Omzet servis (Rp)', 'Modal sparepart (Rp)', 'Laba kotor (Rp)', 'Nilai stok (Rp)'],
            $rows);
    }

    public function audit(Request $request, OwnerBranchContext $owner): View
    {
        $filters = $request->validate([
            'cabang' => ['nullable', 'string', 'max:10'],
            'jenis' => ['nullable', 'string', 'max:30'],
            'dari' => ['nullable', 'date_format:Y-m-d'],
            'sampai' => ['nullable', 'date_format:Y-m-d'],
        ]);
        $tz = config('orders.number_timezone');
        $branches = Branch::query()->orderBy('code')->get(['id', 'code', 'name']);
        $branch = $branches->firstWhere('code', $filters['cabang'] ?? null);
        $group = AuditActions::isGroup($filters['jenis'] ?? null) ? $filters['jenis'] : null;

        // AuditLog tanpa scope cabang (branch_id nullable): Owner boleh melihat semua cabang.
        $logs = AuditLog::query()
            ->when($branch, fn ($q) => $q->where('branch_id', $branch->id))
            ->when($group, fn ($q) => $q->where('action', 'like', $group.'.%'))
            ->when($filters['dari'] ?? null, fn ($q, $date) => $q->where('created_at', '>=', Carbon::parse($date, $tz)->startOfDay()->utc()))
            ->when($filters['sampai'] ?? null, fn ($q, $date) => $q->where('created_at', '<=', Carbon::parse($date, $tz)->endOfDay()->utc()))
            ->orderByDesc('id')
            ->paginate(self::AUDIT_PER_PAGE)
            ->withQueryString();

        $items = collect($logs->items());
        $users = User::query()->whereIn('id', $items->pluck('user_id')->filter()->unique())->pluck('name', 'id');

        // Nomor nota dibaca per cabang lewat OwnerBranchContext (scope cabang tetap berlaku).
        $orders = collect();
        foreach ($items->where('subject_type', 'order')->groupBy('branch_id') as $branchId => $logsOfBranch) {
            $logBranch = $branches->firstWhere('id', (int) $branchId);
            if ($logBranch !== null) {
                $orders = $orders->union($owner->run($logBranch, fn () => Order::query()
                    ->whereIn('id', $logsOfBranch->pluck('subject_id')->unique())->pluck('order_number', 'id')));
            }
        }

        return view('owner.audit-log', [
            'logs' => $logs,
            'users' => $users,
            'orders' => $orders,
            'branches' => $branches,
            'groups' => AuditActions::GROUPS,
            'filters' => ['cabang' => $branch?->code, 'jenis' => $group, 'dari' => $filters['dari'] ?? null, 'sampai' => $filters['sampai'] ?? null],
        ]);
    }
}
