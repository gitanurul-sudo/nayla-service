<?php

namespace App\Modules\Reports\Queries;

use App\Modules\Reports\Support\ReportPeriod;
use App\Support\Branches\Branch;
use App\Support\Branches\OwnerBranchContext;
use Illuminate\Support\Collection;

/**
 * Ringkasan per cabang + gabungan untuk Owner (Slice 10A, keputusan 2a). Tiap cabang dihitung
 * dengan query laporan yang SAMA seperti Admin, dijalankan di OwnerBranchContext (scope cabang
 * tetap berlaku; tanpa bypass). Gabungan = jumlah angka per cabang.
 */
final class OwnerOverview
{
    public function __construct(
        private readonly OwnerBranchContext $owner,
        private readonly DashboardStats $stats,
        private readonly FinanceReport $finance,
        private readonly InventoryReport $inventory,
        private readonly StuckOrders $stuck,
    ) {}

    /** @return Collection<int, Branch> semua cabang (nonaktif tetap tampil untuk riwayat). */
    public function branches(): Collection
    {
        return Branch::query()->orderBy('code')->get(['id', 'code', 'name', 'address', 'is_active']);
    }

    /**
     * @return array{rows: list<array{branch: Branch, received: int, completed: int, cancelled: int, active: int, ready: int, cash: int, revenue: int, cost: int, profit: int, cost_unknown: int, stock_value: int, low_stock: int}>, total: array<string, int>}
     */
    public function summary(ReportPeriod $period): array
    {
        $rows = $this->branches()->map(fn (Branch $branch) => $this->owner->run($branch, function () use ($branch, $period) {
            $cards = $this->stats->statusCards($period);
            $finance = $this->finance->summary($period);
            $stock = $this->inventory->summary();
            $snapshot = $cards['snapshot'];

            return [
                'branch' => $branch,
                'received' => (int) $cards['received'],
                'completed' => (int) $cards['completed'],
                'cancelled' => (int) $cards['cancelled'],
                'active' => (int) array_sum(array_diff_key($snapshot, ['siap_diambil' => 0])),
                'ready' => (int) ($snapshot['siap_diambil'] ?? 0),
                'inspecting' => (int) ($snapshot['dalam_pemeriksaan'] ?? 0),
                'awaiting' => (int) ($snapshot['menunggu_persetujuan'] ?? 0),
                'repairing' => (int) ($snapshot['dalam_perbaikan'] ?? 0),
                'cash' => (int) $finance['cash']['net'],
                'revenue' => $finance['revenue'],
                'cost' => $finance['cost'],
                'profit' => $finance['profit'],
                'cost_unknown' => $finance['cost_unknown'],
                'stock_value' => $stock['value'],
                'low_stock' => $stock['low'] + $stock['out'],
                'stuck' => $this->stuck->count(),
            ];
        }))->values()->all();

        $total = [];
        foreach (['received', 'completed', 'cancelled', 'active', 'ready', 'inspecting', 'awaiting', 'repairing', 'cash', 'revenue', 'cost', 'profit', 'cost_unknown', 'stock_value', 'low_stock', 'stuck'] as $key) {
            $total[$key] = (int) array_sum(array_column($rows, $key));
        }

        return ['rows' => $rows, 'total' => $total];
    }
}
