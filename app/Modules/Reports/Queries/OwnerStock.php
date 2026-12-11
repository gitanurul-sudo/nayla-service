<?php

namespace App\Modules\Reports\Queries;

use App\Modules\Inventory\Enums\StockMovementType;
use App\Modules\Inventory\Models\SparePart;
use App\Modules\Inventory\Models\StockBalance;
use App\Modules\Inventory\Models\StockMovement;
use App\Modules\Purchases\Models\Purchase;
use App\Support\Branches\Branch;
use App\Support\Branches\OwnerBranchContext;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

/**
 * Stok sparepart semua cabang untuk Owner (Slice 12A; keputusan 1, 5d, 5e).
 *
 * Data tiap cabang dibaca lewat OwnerBranchContext (scope cabang tetap berlaku, tanpa bypass).
 * - Status: habis (0), menipis (<= stok minimum, satu angka untuk semua cabang), aman.
 *   Stok 0 yang belum pernah distok di toko itu (tidak ada saldo), minimum 0, tanpa pemakaian = "kosong"
 *   (belum distok; bukan barang habis). Pernah distok lalu 0 = habis.
 *   Katalog berisi ribuan barang yang sebagian besar tidak disetok, jadi tidak boleh ikut "habis".
 * - Perkiraan habis: stok / rata-rata pemakaian bersih per hari selama 30 hari terakhir.
 * - Saran belanja: isi sampai max(2 × stok minimum, pemakaian 30 hari).
 */
final class OwnerStock
{
    public const USAGE_DAYS = 30;

    /** Perkiraan habis <= sekian hari ikut ditandai "segera habis". */
    public const SOON_DAYS = 7;

    public function __construct(private readonly OwnerBranchContext $owner) {}

    /** @return Collection<int, Branch> */
    public function branches(): Collection
    {
        return Branch::query()->where('is_active', true)->orderBy('code')->get(['id', 'code', 'name']);
    }

    /**
     * @return array{branches: Collection<int, Branch>, rows: list<array<string, mixed>>}
     */
    public function matrix(): array
    {
        $branches = $this->branches();
        $parts = SparePart::query()->where('is_active', true)
            ->with('category:id,name')
            ->orderBy('name')
            ->get(['id', 'spare_part_category_id', 'name', 'sku', 'min_stock']);

        $since = CarbonImmutable::now()->subDays(self::USAGE_DAYS);
        $perBranch = [];
        foreach ($branches as $branch) {
            $perBranch[$branch->id] = $this->owner->run($branch, fn () => [
                'balances' => StockBalance::query()->get(['spare_part_id', 'available', 'last_cost'])->keyBy('spare_part_id'),
                'usage' => $this->netUsageSince($since),
            ]);
        }

        $rows = [];
        foreach ($parts as $part) {
            $cells = [];
            foreach ($branches as $branch) {
                $balance = $perBranch[$branch->id]['balances']->get($part->id);
                $cells[$branch->id] = $this->cell(
                    $balance !== null,
                    (int) ($balance?->available ?? 0),
                    (int) $part->min_stock,
                    (int) ($perBranch[$branch->id]['usage'][$part->id] ?? 0),
                    $balance?->last_cost === null ? null : (int) $balance->last_cost,
                );
            }

            $rows[] = [
                'part' => $part,
                'category' => $part->category?->name ?? 'Tanpa kategori',
                'min_stock' => (int) $part->min_stock,
                'cells' => $cells,
                'total' => array_sum(array_column($cells, 'available')),
                'worst' => $this->worstStatus($cells),
            ];
        }

        return ['branches' => $branches, 'rows' => $rows];
    }

    /**
     * Daftar belanja per cabang: semua yang habis, menipis, atau segera habis.
     *
     * @param  list<array<string, mixed>>  $rows
     * @return array<int, array{items: list<array<string, mixed>>, total_cost: int, unknown_cost: int}>
     */
    public function shoppingList(array $rows): array
    {
        $lists = [];
        foreach ($rows as $row) {
            foreach ($row['cells'] as $branchId => $cell) {
                if ($cell['status'] === 'aman' || $cell['suggest'] === 0) {
                    continue;
                }
                $lists[$branchId] ??= ['items' => [], 'total_cost' => 0, 'unknown_cost' => 0];
                $cost = $cell['last_cost'] === null ? null : $cell['suggest'] * $cell['last_cost'];
                $lists[$branchId]['items'][] = [
                    'part' => $row['part'], 'category' => $row['category'], 'min_stock' => $row['min_stock'],
                    'available' => $cell['available'], 'status' => $cell['status'], 'days_left' => $cell['days_left'],
                    'suggest' => $cell['suggest'], 'last_cost' => $cell['last_cost'], 'cost' => $cost,
                ];
                if ($cost === null) {
                    $lists[$branchId]['unknown_cost']++;
                } else {
                    $lists[$branchId]['total_cost'] += $cost;
                }
            }
        }

        return $lists;
    }

    /**
     * Riwayat harga modal pembelian satu sparepart di semua cabang (12 bulan terakhir), terbaru dulu.
     *
     * @return array{lines: list<array<string, mixed>>, last: ?int, previous: ?int, min: ?int, max: ?int, average: ?int}
     */
    public function costHistory(SparePart $part): array
    {
        $since = CarbonImmutable::now('Asia/Jakarta')->subMonths(12)->toDateString();
        $lines = [];

        foreach ($this->branches() as $branch) {
            $purchases = $this->owner->run($branch, fn () => Purchase::query()
                ->where('purchased_on', '>=', $since)
                ->whereHas('items', fn ($q) => $q->where('spare_part_id', $part->id))
                ->with(['supplier:id,name', 'items' => fn ($q) => $q->where('spare_part_id', $part->id)])
                ->get(['id', 'branch_id', 'supplier_id', 'purchased_on', 'created_at']));

            foreach ($purchases as $purchase) {
                foreach ($purchase->items as $item) {
                    $lines[] = [
                        'date' => $purchase->purchased_on,
                        'created_at' => $purchase->created_at,
                        'branch' => $branch,
                        'supplier' => $purchase->supplier?->name,
                        'quantity' => (int) $item->quantity,
                        'unit_cost' => (int) $item->unit_cost,
                    ];
                }
            }
        }

        usort($lines, fn (array $a, array $b) => [$b['date'], $b['created_at']] <=> [$a['date'], $a['created_at']]);
        $costs = array_column($lines, 'unit_cost');
        $quantities = array_column($lines, 'quantity');

        return [
            'lines' => $lines,
            'last' => $costs[0] ?? null,
            'previous' => $costs[1] ?? null,
            'min' => $costs === [] ? null : min($costs),
            'max' => $costs === [] ? null : max($costs),
            // Rata-rata tertimbang jumlah barang.
            'average' => array_sum($quantities) > 0
                ? (int) round(array_sum(array_map(fn ($c, $q) => $c * $q, $costs, $quantities)) / array_sum($quantities))
                : null,
        ];
    }

    /**
     * Pemakaian bersih per sparepart sejak tanggal tertentu (cabang dari konteks): pemakaian dikurangi
     * pengembalian dari pesanan.
     *
     * @return array<int, int>
     */
    private function netUsageSince(CarbonImmutable $since): array
    {
        return StockMovement::query()
            ->where('created_at', '>=', $since)
            ->whereIn('type', [StockMovementType::Pemakaian->value, StockMovementType::Pengembalian->value, StockMovementType::PengembalianRusak->value])
            ->groupBy('spare_part_id')
            ->selectRaw('spare_part_id, sum(case when type = ? then -quantity else 0 end) as used', [StockMovementType::Pemakaian->value])
            ->selectRaw('sum(case when type in (?, ?) then abs(quantity) + abs(damaged_quantity) else 0 end) as returned', [StockMovementType::Pengembalian->value, StockMovementType::PengembalianRusak->value])
            ->get()
            ->mapWithKeys(fn ($row) => [(int) $row->spare_part_id => max(0, (int) $row->used - (int) $row->returned)])
            ->all();
    }

    /** @return array{available: int, usage: int, days_left: ?int, status: string, suggest: int, last_cost: ?int} */
    private function cell(bool $everStocked, int $available, int $min, int $usage, ?int $lastCost): array
    {
        $daily = $usage / self::USAGE_DAYS;
        // Stok 0 sudah "habis"; perkiraan hanya untuk stok yang masih ada dan pernah dipakai.
        $daysLeft = $available > 0 && $daily > 0 ? (int) floor($available / $daily) : null;

        $status = match (true) {
            $available === 0 && ! $everStocked && $min === 0 && $usage === 0 => 'kosong',
            $available === 0 => 'habis',
            $available <= $min => 'menipis',
            $daysLeft !== null && $daysLeft <= self::SOON_DAYS => 'segera',
            default => 'aman',
        };

        $target = max($min * 2, $usage);

        return [
            'available' => $available,
            'usage' => $usage,
            'days_left' => $daysLeft,
            'status' => $status,
            'suggest' => max(0, $target - $available),
            'last_cost' => $lastCost,
        ];
    }

    /** @param array<int, array{status: string}> $cells */
    private function worstStatus(array $cells): string
    {
        $statuses = array_column($cells, 'status');
        foreach (['habis', 'menipis', 'segera'] as $status) {
            if (in_array($status, $statuses, true)) {
                return $status;
            }
        }

        return in_array('aman', $statuses, true) ? 'aman' : 'kosong';
    }
}
