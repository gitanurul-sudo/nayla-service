<?php

namespace App\Modules\Reports\Queries;

use App\Modules\Inventory\Enums\StockMovementType;
use App\Modules\Inventory\Models\StockMovement;
use App\Modules\Orders\Enums\ServiceStatus;
use App\Modules\Orders\Models\Order;
use App\Modules\Orders\Models\OrderStatusHistory;
use App\Modules\Payments\Enums\PaymentMethod;
use App\Modules\Payments\Enums\PaymentType;
use App\Modules\Payments\Models\Payment;
use App\Modules\Purchases\Models\Purchase;
use App\Modules\Reports\Support\ReportPeriod;
use Carbon\CarbonImmutable;

/**
 * Angka laporan harian SATU cabang (cabang dari konteks: staf, OwnerBranchContext, atau sistem),
 * Slice 12C. Semua query lewat model ber-scope cabang; tanggal = hari kalender WIB.
 */
final class DailyReport
{
    public function __construct(private readonly DashboardStats $stats) {}

    public static function today(): CarbonImmutable
    {
        return CarbonImmutable::now(ReportPeriod::timezone())->startOfDay();
    }

    /**
     * @return array{
     *     date: string, received: int, completed: int, cancelled: int,
     *     payments: array<string, array{in: int, refund: int, count: int}>, cash_in: int, cash_refund: int, expected_cash: int,
     *     income_total: int, refund_total: int,
     *     parts_used: int, parts_cost: int, parts_returned: int,
     *     purchases: int, purchase_total: int
     * }
     */
    public function forDay(CarbonImmutable $date): array
    {
        $period = ReportPeriod::between($date, $date);
        [$start, $end] = [$period->start(), $period->end()];

        $payments = [];
        foreach (PaymentMethod::cases() as $method) {
            $payments[$method->value] = ['in' => 0, 'refund' => 0, 'count' => 0];
        }
        $rows = Payment::query()
            ->where('paid_at', '>=', $start)->where('paid_at', '<', $end)
            ->selectRaw('method, type, coalesce(sum(amount), 0) as total, count(*) as n')
            ->groupBy('method', 'type')
            ->get();
        foreach ($rows as $row) {
            $method = $row->method instanceof PaymentMethod ? $row->method->value : (string) $row->method;
            $key = $row->type === PaymentType::Refund ? 'refund' : 'in';
            $payments[$method][$key] += (int) $row->getAttribute('total');
            if ($key === 'in') {
                $payments[$method]['count'] += (int) $row->getAttribute('n');
            }
        }
        $cash = $payments[PaymentMethod::Tunai->value];

        $usage = StockMovement::query()
            ->where('created_at', '>=', $start)->where('created_at', '<', $end)
            ->whereIn('type', [StockMovementType::Pemakaian, StockMovementType::Pengembalian, StockMovementType::PengembalianRusak])
            ->get(['type', 'quantity', 'damaged_quantity', 'unit_cost']);
        $used = $usage->where('type', StockMovementType::Pemakaian);
        $returned = $usage->whereIn('type', [StockMovementType::Pengembalian, StockMovementType::PengembalianRusak]);

        $purchases = Purchase::query()->whereDate('purchased_on', $date->toDateString())
            ->selectRaw('count(*) as n, coalesce(sum(total), 0) as total')->first();

        return [
            'date' => $date->toDateString(),
            'received' => Order::query()->where('created_at', '>=', $start)->where('created_at', '<', $end)->count(),
            'completed' => $this->stats->completed($period),
            'cancelled' => OrderStatusHistory::query()->where('to_status', ServiceStatus::Dibatalkan)
                ->where('created_at', '>=', $start)->where('created_at', '<', $end)
                ->whereHas('order')->distinct()->count('order_id'),
            'payments' => $payments,
            'cash_in' => $cash['in'],
            'cash_refund' => $cash['refund'],
            'expected_cash' => $cash['in'] - $cash['refund'],
            'income_total' => (int) array_sum(array_column($payments, 'in')),
            'refund_total' => (int) array_sum(array_column($payments, 'refund')),
            'parts_used' => (int) -$used->sum('quantity'),
            'parts_cost' => (int) $used->sum(fn (StockMovement $m) => -$m->quantity * (int) $m->unit_cost),
            'parts_returned' => (int) $returned->sum(fn (StockMovement $m) => $m->quantity + $m->damaged_quantity),
            'purchases' => (int) $purchases?->getAttribute('n'),
            'purchase_total' => (int) $purchases?->getAttribute('total'),
        ];
    }

    /**
     * Pembayaran/refund yang DICATAT setelah toko ditutup untuk tanggal itu (keputusan 4a).
     */
    public function recordedAfter(CarbonImmutable $date, CarbonImmutable $closedAt): int
    {
        $period = ReportPeriod::between($date, $date);

        return Payment::query()
            ->where('paid_at', '>=', $period->start())->where('paid_at', '<', $period->end())
            ->where('created_at', '>', $closedAt)
            ->count();
    }
}
