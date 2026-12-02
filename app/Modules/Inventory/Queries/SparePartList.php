<?php

namespace App\Modules\Inventory\Queries;

use App\Modules\Inventory\Models\SparePart;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;

/**
 * Daftar katalog sparepart (global) + saldo cabang login (FR-ADM-INV-01/05).
 * Stok terkini tidak ikut filter tanggal. Tanpa cache: stok berubah tiap mutasi.
 */
final class SparePartList
{
    public const PER_PAGE = 20;

    /**
     * @return LengthAwarePaginator<int, SparePart>
     */
    public function paginate(string $keyword, ?int $categoryId, ?int $deviceModelId, bool $onlyLow = false): LengthAwarePaginator
    {
        $like = '%'.addcslashes($keyword, '%_').'%';

        return SparePart::query()
            ->with(['category:id,name', 'deviceModels:id,brand,name', 'branchBalance:id,spare_part_id,available'])
            ->when($keyword !== '', fn (Builder $query) => $query->where(fn (Builder $query) => $query
                ->where('name', 'like', $like)
                ->orWhere('sku', 'like', $like)))
            ->when($categoryId, fn (Builder $query) => $query->where('spare_part_category_id', $categoryId))
            ->when($deviceModelId, fn (Builder $query) => $query->whereHas('deviceModels', fn (Builder $query) => $query->whereKey($deviceModelId)))
            ->when($onlyLow, fn (Builder $query) => $query->where('is_active', true)->where(fn (Builder $query) => $query
                ->whereDoesntHave('branchBalance', fn (Builder $query) => $query->where('available', '>', 0))
                ->orWhereHas('branchBalance', fn (Builder $query) => $query->whereColumn('stock_balances.available', '<=', 'spare_parts.min_stock'))))
            ->orderByDesc('is_active')
            ->orderBy('name')
            ->paginate(self::PER_PAGE)
            ->withQueryString();
    }
}
