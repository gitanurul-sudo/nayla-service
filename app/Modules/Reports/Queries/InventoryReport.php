<?php

namespace App\Modules\Reports\Queries;

use App\Modules\Inventory\Models\SparePart;
use Illuminate\Support\Collection;

/**
 * Ringkasan inventori cabang login untuk laporan (FR-ADM-REP-07 "inventori terpisah", FR-ADM-INV-05).
 * Stok terkini: TIDAK ikut filter tanggal. Nilai stok = tersedia × harga modal terakhir.
 */
final class InventoryReport
{
    /**
     * @return Collection<int, array{name: string, sku: ?string, category: ?string, available: int, damaged: int, min_stock: int, last_cost: ?int, value: int, low: bool}>
     */
    public function rows(): Collection
    {
        return SparePart::query()
            ->where('is_active', true)
            ->with(['category:id,name', 'branchBalance:id,spare_part_id,available,damaged,last_cost'])
            ->orderBy('name')
            ->get(['id', 'spare_part_category_id', 'name', 'sku', 'min_stock'])
            ->map(function (SparePart $part) {
                $available = (int) ($part->branchBalance?->available ?? 0);
                $cost = $part->branchBalance?->last_cost;

                return [
                    'name' => $part->name,
                    'sku' => $part->sku,
                    'category' => $part->category?->name,
                    'available' => $available,
                    'damaged' => (int) ($part->branchBalance?->damaged ?? 0),
                    'min_stock' => (int) $part->min_stock,
                    'last_cost' => $cost === null ? null : (int) $cost,
                    'value' => $available * (int) $cost,
                    'low' => $available <= (int) $part->min_stock,
                ];
            });
    }

    /**
     * @param  Collection<int, array{available: int, value: int, low: bool, damaged: int}>|null  $rows
     * @return array{items: int, low: int, out: int, damaged: int, value: int}
     */
    public function summary(?Collection $rows = null): array
    {
        $rows ??= $this->rows();

        return [
            'items' => $rows->count(),
            'low' => $rows->where('low', true)->where('available', '>', 0)->count(),
            'out' => $rows->where('available', 0)->count(),
            'damaged' => (int) $rows->sum('damaged'),
            'value' => (int) $rows->sum('value'),
        ];
    }
}
