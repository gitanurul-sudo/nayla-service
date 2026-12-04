<?php

namespace App\Modules\Inventory\Queries;

use App\Modules\Inventory\Enums\TransferStatus;
use App\Modules\Inventory\Models\StockTransfer;
use App\Support\Branches\TrustedBranchResolver;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;

/**
 * Satu-satunya jalur baca transfer stok (Slice 9A). Transfer adalah data DUA cabang, jadi tidak
 * memakai scope cabang otomatis; sebagai gantinya setiap query di sini dibatasi eksplisit ke cabang
 * cabang tepercaya (TrustedBranchResolver: akun staf, atau toko yang dikelola Owner — Slice 13A; bukan input):
 * - keluar  = from_branch_id cabang ini (boleh dibatalkan selama dalam perjalanan);
 * - masuk   = to_branch_id cabang ini (boleh diterima selama dalam perjalanan).
 * Hanya data transfer & item (sparepart, jumlah); saldo/ledger cabang lain tidak pernah dibaca.
 */
final class TransferBoard
{
    public function __construct(private readonly TrustedBranchResolver $branches) {}

    /** @return Builder<StockTransfer> */
    public function outgoing(): Builder
    {
        return StockTransfer::query()->where('from_branch_id', $this->branches->forRead());
    }

    /** @return Builder<StockTransfer> */
    public function incoming(): Builder
    {
        return StockTransfer::query()->where('to_branch_id', $this->branches->forRead());
    }

    /**
     * Jumlah transfer dalam perjalanan dari/ke cabang (cek nonaktifkan cabang, CLI; hanya angka).
     */
    public function inTransitInvolving(int $branchId): int
    {
        return StockTransfer::query()->where('status', TransferStatus::DalamPerjalanan)
            ->where(fn (Builder $q) => $q->where('from_branch_id', $branchId)->orWhere('to_branch_id', $branchId))
            ->count();
    }

    /** @return Collection<int, StockTransfer> */
    public function pending(Builder $query): Collection
    {
        return $query->where('status', TransferStatus::DalamPerjalanan)
            ->with(['fromBranch:id,code,name', 'toBranch:id,code,name', 'sender:id,name', 'items.sparePart:id,name'])
            ->orderBy('id')->get();
    }

    /** @return Collection<int, StockTransfer> */
    public function recent(Builder $query, int $limit = 10): Collection
    {
        return $query->where('status', '!=', TransferStatus::DalamPerjalanan)
            ->with(['fromBranch:id,code,name', 'toBranch:id,code,name', 'items.sparePart:id,name'])
            ->latest('id')->limit($limit)->get();
    }
}
