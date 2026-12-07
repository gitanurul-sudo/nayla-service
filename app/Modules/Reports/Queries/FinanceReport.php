<?php

namespace App\Modules\Reports\Queries;

use App\Modules\Diagnosis\Enums\QuoteStatus;
use App\Modules\Diagnosis\Models\Quote;
use App\Modules\Orders\Enums\ServiceStatus;
use App\Modules\Orders\Models\Order;
use App\Modules\Orders\Models\OrderStatusHistory;
use App\Modules\Payments\Enums\PaymentType;
use App\Modules\Payments\Models\Payment;
use App\Modules\Repairs\Models\PartUsage;
use App\Modules\Reports\Support\ReportPeriod;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

/**
 * Laporan keuangan (FR-ADM-REP-02..06, §15, §16.13). Semua lewat model ber-scope cabang.
 *
 * - Pemasukan Kas: pembayaran − refund per tanggal bayar (DP ikut). Terpisah dari Laba Kotor.
 * - Laba Kotor per pesanan Selesai (OD-11: tanggal riwayat status ke Selesai) =
 *   harga servis final (penawaran disetujui versi berlaku; klaim garansi = Rp 0)
 *   − snapshot modal sparepart terpakai (part_usages.unit_cost × qty bersih setelah retur).
 *   Gaji & biaya operasional tidak dikurangkan (§15.2, AT-37).
 * - Modal tanpa harga (stok awal tanpa harga beli) dihitung Rp 0 dan ditandai.
 *
 * Sengaja tanpa cache: pembayaran boleh dicatat mundur sehingga periode lampau bisa berubah.
 */
final class FinanceReport
{
    public const SCALES = ['harian' => 'Harian', 'mingguan' => 'Mingguan', 'bulanan' => 'Bulanan'];

    /** Batas jumlah batang grafik; lebih dari ini skala dinaikkan otomatis. */
    private const MAX_BUCKETS = ['harian' => 62, 'mingguan' => 60];

    public function __construct(private readonly DashboardStats $stats) {}

    /**
     * Pesanan Selesai dalam periode + pendapatan, modal, laba (urut terbaru selesai).
     *
     * @return Collection<int, array{order: Order, completed_at: CarbonImmutable, revenue: int, cost: int, profit: int, cost_unknown: bool}>
     */
    public function completedOrders(ReportPeriod $period): Collection
    {
        $orders = Order::query()
            ->select(['orders.id', 'order_number', 'customer_id', 'service_category_id', 'device_brand', 'device_model', 'warranty_of_order_id'])
            ->addSelect(['completed_at' => OrderStatusHistory::query()->selectRaw('max(created_at)')
                ->whereColumn('order_status_histories.order_id', 'orders.id')
                ->where('to_status', ServiceStatus::Selesai)])
            ->whereIn('orders.id', OrderStatusHistory::query()->select('order_id')
                ->where('to_status', ServiceStatus::Selesai)
                ->where('created_at', '>=', $period->start())
                ->where('created_at', '<', $period->end()))
            ->with(['customer:id,name,phone', 'serviceCategory:id,name'])
            ->get();

        if ($orders->isEmpty()) {
            return collect();
        }

        $ids = $orders->modelKeys();
        // Urut versi naik → pluck menyimpan versi berlaku (terakhir) per pesanan.
        $revenue = Quote::query()->whereIn('order_id', $ids)->where('status', QuoteStatus::Disetujui)
            ->orderBy('version_number')->pluck('total', 'order_id');
        $costs = PartUsage::query()->whereIn('order_id', $ids)->groupBy('order_id')
            ->select('order_id')
            ->selectRaw('coalesce(sum((quantity - returned_quantity) * coalesce(unit_cost, 0)), 0) as cost')
            ->selectRaw('coalesce(sum(case when unit_cost is null and quantity > returned_quantity then 1 else 0 end), 0) as unknown')
            ->get()->keyBy('order_id');

        return $orders->map(function (Order $order) use ($revenue, $costs) {
            $id = (int) $order->getKey();
            $income = (int) ($revenue[$id] ?? 0);
            $cost = (int) $costs->get($id)?->getAttribute('cost');

            return [
                'order' => $order,
                'completed_at' => CarbonImmutable::parse($order->getAttribute('completed_at'), 'UTC'),
                'revenue' => $income,
                'cost' => $cost,
                'profit' => $income - $cost,
                'cost_unknown' => (int) $costs->get($id)?->getAttribute('unknown') > 0,
            ];
        })->sortByDesc(fn (array $row) => [$row['completed_at']->getTimestamp(), $row['order']->getKey()])->values();
    }

    /**
     * @param  Collection<int, array{revenue: int, cost: int, profit: int, cost_unknown: bool}>|null  $rows
     * @return array{cash: array{gross: int, refund: int, net: int, count: int}, completed: int, revenue: int, cost: int, profit: int, cost_unknown: int}
     */
    public function summary(ReportPeriod $period, ?Collection $rows = null): array
    {
        $rows ??= $this->completedOrders($period);

        return [
            'cash' => $this->stats->cashIncome($period),
            'completed' => $rows->count(),
            'revenue' => (int) $rows->sum('revenue'),
            'cost' => (int) $rows->sum('cost'),
            'profit' => (int) $rows->sum('profit'),
            'cost_unknown' => $rows->where('cost_unknown', true)->count(),
        ];
    }

    /**
     * Rekap per kategori layanan: Masuk (pesanan diterima dalam periode), Selesai, Omzet, Laba kotor.
     * Selesai/Omzet/Laba memakai baris completedOrders() sehingga totalnya sama dengan ringkasan.
     * Baris kategori tanpa aktivitas dalam periode tidak ditampilkan; "Tanpa kategori" selalu terakhir.
     *
     * @param  list<array{id: int, name: string, is_active: bool}>  $categories
     * @param  Collection<int, array{order: Order, revenue: int, profit: int}>|null  $rows
     * @return list<array{id: int|null, name: string, received: int, completed: int, revenue: int, profit: int}>
     */
    public function byCategory(ReportPeriod $period, array $categories, ?Collection $rows = null): array
    {
        $rows ??= $this->completedOrders($period);

        $received = Order::query()
            ->where('created_at', '>=', $period->start())
            ->where('created_at', '<', $period->end())
            ->groupBy('service_category_id')
            ->selectRaw('service_category_id, COUNT(*) AS total')
            ->pluck('total', 'service_category_id');

        $result = [];
        foreach ([...$categories, ['id' => null, 'name' => 'Tanpa kategori']] as $category) {
            $id = $category['id'];
            $done = $rows->filter(fn (array $row) => (isset($row['order']->service_category_id) ? (int) $row['order']->service_category_id : null) === $id);
            $line = [
                'id' => $id,
                'name' => $category['name'],
                'received' => (int) ($received[$id ?? ''] ?? 0),
                'completed' => $done->count(),
                'revenue' => (int) $done->sum('revenue'),
                'profit' => (int) $done->sum('profit'),
            ];

            if ($line['received'] > 0 || $line['completed'] > 0) {
                $result[] = $line;
            }
        }

        $named = array_filter($result, fn (array $line) => $line['id'] !== null);
        usort($named, fn (array $a, array $b) => [$b['revenue'], $b['received']] <=> [$a['revenue'], $a['received']]);

        return [...$named, ...array_values(array_filter($result, fn (array $line) => $line['id'] === null))];
    }

    /** Skala grafik: pilihan pengguna atau otomatis dari panjang periode, dinaikkan bila batang terlalu banyak. */
    public function scale(ReportPeriod $period, ?string $requested): string
    {
        $scale = array_key_exists((string) $requested, self::SCALES) ? (string) $requested
            : ($period->days() <= 31 ? 'harian' : ($period->days() <= 120 ? 'mingguan' : 'bulanan'));

        if ($scale === 'harian' && $period->days() > self::MAX_BUCKETS['harian']) {
            $scale = 'mingguan';
        }
        if ($scale === 'mingguan' && $period->days() / 7 > self::MAX_BUCKETS['mingguan']) {
            $scale = 'bulanan';
        }

        return $scale;
    }

    /**
     * Deret per batang: kas bersih (tanggal bayar) & laba kotor (tanggal Selesai).
     *
     * @param  Collection<int, array{completed_at: CarbonImmutable, revenue: int, profit: int}>|null  $rows
     * @return list<array{key: string, label: string, cash: int, revenue: int, profit: int, completed: int}>
     */
    public function series(ReportPeriod $period, string $scale, ?Collection $rows = null): array
    {
        $rows ??= $this->completedOrders($period);
        $tz = ReportPeriod::timezone();
        $buckets = [];

        for ($day = $period->from; $day->lte($period->to); $day = $day->addDay()) {
            $key = $this->bucketKey($day, $scale);
            $buckets[$key] ??= ['key' => $key, 'label' => $this->bucketLabel($day, $scale), 'cash' => 0, 'revenue' => 0, 'profit' => 0, 'completed' => 0];
        }

        $payments = Payment::query()
            ->where('paid_at', '>=', $period->start())
            ->where('paid_at', '<', $period->end())
            ->get(['type', 'amount', 'paid_at']);

        foreach ($payments as $payment) {
            $key = $this->bucketKey(CarbonImmutable::parse($payment->paid_at)->setTimezone($tz), $scale);
            if (isset($buckets[$key])) {
                $buckets[$key]['cash'] += $payment->type === PaymentType::Refund ? -$payment->amount : $payment->amount;
            }
        }

        foreach ($rows as $row) {
            $key = $this->bucketKey($row['completed_at']->setTimezone($tz), $scale);
            if (isset($buckets[$key])) {
                $buckets[$key]['revenue'] += $row['revenue'];
                $buckets[$key]['profit'] += $row['profit'];
                $buckets[$key]['completed']++;
            }
        }

        return array_values($buckets);
    }

    /**
     * Laporan tahunan: per bulan tahun ini vs tahun sebelumnya (§16.13, §16.16 #16).
     *
     * @return array{year: int, months: list<array{label: string, current: array, previous: array}>, totals: array{current: array, previous: array}, ytd: ?array{months: int, current: array, previous: array}}
     */
    public function annual(int $year): array
    {
        $current = $this->series(ReportPeriod::year($year), 'bulanan');
        $previous = $this->series(ReportPeriod::year($year - 1), 'bulanan');
        $sum = fn (array $rows) => [
            'cash' => array_sum(array_column($rows, 'cash')),
            'revenue' => array_sum(array_column($rows, 'revenue')),
            'profit' => array_sum(array_column($rows, 'profit')),
            'completed' => array_sum(array_column($rows, 'completed')),
        ];

        $months = [];
        foreach ($current as $i => $row) {
            $months[] = ['label' => CarbonImmutable::create($year, $i + 1, 1)->locale('id')->translatedFormat('F'), 'current' => $row, 'previous' => $previous[$i]];
        }

        // Tahun berjalan: banding adil s/d bulan ini (bulan yang sama tahun lalu).
        $now = CarbonImmutable::now(ReportPeriod::timezone());
        $ytd = null;
        if ($year === $now->year) {
            $upTo = $now->month;
            $ytd = ['months' => $upTo, 'current' => $sum(array_slice($current, 0, $upTo)), 'previous' => $sum(array_slice($previous, 0, $upTo))];
        }

        return ['year' => $year, 'months' => $months, 'totals' => ['current' => $sum($current), 'previous' => $sum($previous)], 'ytd' => $ytd];
    }

    /**
     * Transaksi kas untuk ekspor (satu baris per pembayaran/refund).
     *
     * @return Collection<int, array{paid_at: CarbonImmutable, order_number: string, type: string, method: string, amount: int, note: ?string}>
     */
    public function cashTransactions(ReportPeriod $period): Collection
    {
        $payments = Payment::query()
            ->where('paid_at', '>=', $period->start())
            ->where('paid_at', '<', $period->end())
            ->orderBy('paid_at')->orderBy('id')
            ->get(['id', 'order_id', 'type', 'method', 'amount', 'paid_at', 'note']);
        $numbers = Order::query()->whereIn('id', $payments->pluck('order_id')->unique()->all())->pluck('order_number', 'id');

        return $payments->map(fn (Payment $p) => [
            'paid_at' => CarbonImmutable::parse($p->paid_at)->setTimezone(ReportPeriod::timezone()),
            'order_number' => (string) ($numbers[$p->order_id] ?? '—'),
            'type' => $p->type->label(),
            'method' => $p->method->label(),
            'amount' => $p->type === PaymentType::Refund ? -$p->amount : $p->amount,
            'note' => $p->note,
        ]);
    }

    private function bucketKey(CarbonImmutable $day, string $scale): string
    {
        return match ($scale) {
            'mingguan' => $day->startOfWeek()->toDateString(),
            'bulanan' => $day->format('Y-m'),
            default => $day->toDateString(),
        };
    }

    private function bucketLabel(CarbonImmutable $day, string $scale): string
    {
        $day = $day->locale('id');

        return match ($scale) {
            'mingguan' => $day->startOfWeek()->translatedFormat('j M'),
            'bulanan' => $day->translatedFormat('M Y'),
            default => $day->translatedFormat('j M'),
        };
    }
}
