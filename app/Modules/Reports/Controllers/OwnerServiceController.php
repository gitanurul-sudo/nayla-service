<?php

namespace App\Modules\Reports\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Orders\Enums\ServiceStatus;
use App\Modules\Orders\Models\Order;
use App\Modules\Orders\Queries\ActiveServiceCategories;
use App\Modules\Payments\Queries\Billing;
use App\Modules\Reports\Queries\FinanceReport;
use App\Modules\Reports\Queries\OwnerOverview;
use App\Modules\Reports\Queries\StuckOrders;
use App\Modules\Reports\Support\ReportPeriod;
use App\Support\Branches\Branch;
use App\Support\Branches\OwnerBranchContext;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;

/**
 * Laporan service per cabang untuk Owner (Slice 12B, keputusan 1a 2a): ringkasan tiap toko, daftar
 * pesanan satu toko (baca saja) dengan filter, pesanan macet, dan detail nota.
 * Semua data cabang dibaca lewat OwnerBranchContext (scope cabang tetap berlaku).
 */
class OwnerServiceController extends Controller
{
    public const PER_PAGE = 20;

    public function index(Request $request, OwnerOverview $overview, OwnerBranchContext $owner, StuckOrders $stuck, Billing $billing, FinanceReport $finance, ActiveServiceCategories $categories): View
    {
        $period = ReportPeriod::fromRequest($request);
        $filters = $request->validate([
            'cabang' => ['nullable', 'string', 'max:10'],
            'status' => ['nullable', 'string', 'in:'.implode(',', array_map(fn (ServiceStatus $s) => $s->value, ServiceStatus::cases()))],
            'q' => ['nullable', 'string', 'max:100'],
        ]);
        $category = $categories->parseFilter($request->query('kategori'));
        $categoryList = $categories->withInactive();

        $summary = $overview->summary($period);
        $branches = collect($summary['rows'])->pluck('branch');
        $branch = $branches->firstWhere('code', $filters['cabang'] ?? null)
            ?? $branches->firstWhere('is_active', true)
            ?? $branches->first();

        $stuckCounts = $branches->mapWithKeys(fn (Branch $b) => [$b->id => $owner->run($b, fn () => $stuck->count())]);

        $data = $branch === null ? null : $owner->run($branch, function () use ($filters, $period, $stuck, $billing, $finance, $category, $categoryList) {
            $status = ServiceStatus::tryFrom((string) ($filters['status'] ?? ''));
            $orders = Order::query()
                ->with(['customer:id,name', 'activeAssignment.technician:id,name'])
                ->search(trim((string) ($filters['q'] ?? '')))
                ->when($status, fn ($q) => $q->where('service_status', $status))
                ->inCategory($category)
                ->where('created_at', '>=', $period->start())
                ->where('created_at', '<', $period->end())
                ->latest('created_at')->latest('id')
                ->with('serviceCategory:id,name')
                ->paginate(self::PER_PAGE, ['id', 'order_number', 'customer_id', 'service_category_id', 'device_brand', 'device_model', 'service_status', 'cancellation_fee', 'created_at'])
                ->withQueryString();

            return [
                'orders' => $orders,
                'billing' => $billing->summaries($orders->getCollection()),
                'stuck' => $stuck->list(),
                'byCategory' => $finance->byCategory($period, $categoryList),
            ];
        });

        return view('owner.layanan', [
            'period' => $period,
            'rows' => $summary['rows'],
            'branch' => $branch,
            'stuckCounts' => $stuckCounts,
            'filters' => ['status' => $filters['status'] ?? null, 'q' => $filters['q'] ?? null, 'kategori' => $category],
            'categories' => $categoryList,
            'statuses' => ServiceStatus::cases(),
        ] + ($data ?? ['orders' => null, 'billing' => [], 'stuck' => collect(), 'byCategory' => []]));
    }

    public function show(Branch $branch, int $order, OwnerBranchContext $owner, Billing $billing): View
    {
        return view('owner.layanan-nota', $owner->run($branch, function () use ($order, $billing, $branch) {
            $model = Order::query()->with([
                'customer:id,name,phone',
                'serviceCategory:id,name',
                'receiver:id,name',
                'activeAssignment.technician:id,name',
                'statusHistories' => fn ($q) => $q->latest('created_at')->latest('id'),
                'statusHistories.changer:id,name',
            ])->findOrFail($order);

            return ['branch' => $branch, 'order' => $model, 'bill' => $billing->summary($model)];
        }));
    }
}
