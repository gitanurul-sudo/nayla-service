<?php

namespace App\Modules\Reports\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Orders\Enums\ServiceStatus;
use App\Modules\Orders\Models\Order;
use App\Modules\Payments\Queries\Billing;
use App\Modules\Reports\Queries\DashboardStats;
use App\Modules\Reports\Queries\StuckOrders;
use App\Modules\Reports\Support\ReportPeriod;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;

/**
 * Dashboard Admin (SRS §5.1; FR-ADM-DSH-01..07). Dimiliki Reports karena hanya membaca data.
 * Filter periode (kartu) terpisah dari pencarian tabel Pesanan Terbaru (FR-ADM-DSH-06).
 */
class AdminDashboardController extends Controller
{
    public const LATEST_PER_PAGE = 10;

    public function index(Request $request, DashboardStats $stats, Billing $billing, StuckOrders $stuck): View
    {
        $period = ReportPeriod::fromRequest($request);
        $keyword = mb_substr(trim((string) $request->query('q', '')), 0, 100);
        $status = ServiceStatus::tryFrom((string) $request->query('status', ''));

        $latest = Order::query()
            ->with('customer:id,name,phone')
            ->search($keyword)
            ->when($status, fn ($query) => $query->where('service_status', $status))
            ->latest('created_at')
            ->latest('id')
            ->paginate(self::LATEST_PER_PAGE, ['id', 'order_number', 'customer_id', 'device_brand', 'device_model', 'service_status', 'cancellation_fee', 'created_at'])
            ->withQueryString();

        return view('admin.dashboard', [
            'period' => $period,
            'cards' => $stats->statusCards($period),
            'cash' => $stats->cashIncome($period),
            'latest' => $latest,
            'stuck' => $stuck->list(),
            // Total null = "Belum Ditentukan", bukan Rp0 (FR-ADM-DSH-07).
            'billing' => $billing->summaries($latest->getCollection()),
            'keyword' => $keyword,
            'status' => $status,
            'statuses' => ServiceStatus::cases(),
        ]);
    }
}
