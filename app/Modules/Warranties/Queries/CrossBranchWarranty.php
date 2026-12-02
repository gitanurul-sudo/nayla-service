<?php

namespace App\Modules\Warranties\Queries;

use App\Modules\Orders\Queries\WarrantySourceLookup;
use App\Modules\Warranties\Enums\ClaimDecision;
use App\Modules\Warranties\Models\WarrantyClaim;
use App\Modules\Warranties\Models\WarrantyItem;
use App\Support\Branches\StaffBranchScope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

/**
 * Garansi lintas cabang (Slice 9B; OD-09 keputusan 3a). Pengecualian isolasi terdaftar.
 *
 * - Item garansi nota asal dibaca dari cabang mana pun (baca saja; WarrantyItem tidak bisa diubah).
 *   Pemanggil wajib sudah memvalidasi nota asal lewat Orders\Queries\WarrantySourceLookup
 *   (pelanggan sama, Selesai).
 * - "Klaim ke-N" dihitung dari klaim SEMUA cabang (klaim tidak valid tidak dihitung).
 * - Riwayat klaim per item: hanya nomor klaim, keputusan, nomor nota klaim + kode cabang.
 * Klaim baru selalu ditulis di branch_id cabang staf (BelongsToBranch).
 */
final class CrossBranchWarranty
{
    public function __construct(private readonly WarrantySourceLookup $orders) {}

    /** @return Collection<int, WarrantyItem> item nota asal + counted_claims semua cabang. */
    public function items(int $orderId, array $ids = [], bool $lock = false): Collection
    {
        $query = $this->unscopedItems()->where('order_id', $orderId)
            ->withCount(['claims as counted_claims' => fn ($q) => $q->withoutGlobalScope(StaffBranchScope::class)
                ->where('decision', '!=', ClaimDecision::TidakValid->value)])
            ->orderBy('id');

        if ($ids !== []) {
            $query->whereKey($ids);
        }

        return ($lock ? $query->lockForUpdate() : $query)->get();
    }

    /** @return Collection<int, WarrantyItem> */
    public function itemsByIds(array $ids): Collection
    {
        return $ids === [] ? collect() : $this->unscopedItems()->whereKey($ids)->get(['id', 'order_id', 'label', 'days', 'ends_on'])->keyBy('id');
    }

    public static function countedClaims(int $itemId): int
    {
        return WarrantyClaim::query()->withoutGlobalScope(StaffBranchScope::class)
            ->where('warranty_item_id', $itemId)->where('decision', '!=', ClaimDecision::TidakValid->value)->count();
    }

    /**
     * Riwayat klaim item-item nota ini dari semua cabang.
     *
     * @return Collection<int, array{warranty_item_id: int, claim_order_id: int, claim_number: int, decision: ClaimDecision, order_number: ?string, branch_id: ?int, branch_code: ?string}>
     */
    public function history(int $orderId): Collection
    {
        $claims = WarrantyClaim::query()->withoutGlobalScope(StaffBranchScope::class)
            ->whereIn('warranty_item_id', $this->unscopedItems()->where('order_id', $orderId)->select('id'))
            ->orderBy('id')->get(['id', 'claim_order_id', 'warranty_item_id', 'claim_number', 'decision']);

        return $claims->map(function (WarrantyClaim $claim) {
            $order = $this->orders->summary((int) $claim->claim_order_id);

            return [
                'warranty_item_id' => (int) $claim->warranty_item_id,
                'claim_order_id' => (int) $claim->claim_order_id,
                'claim_number' => (int) $claim->claim_number,
                'decision' => $claim->decision,
                'order_number' => $order?->order_number,
                'branch_id' => $order !== null ? (int) $order->branch_id : null,
                'branch_code' => $order?->branch?->code,
            ];
        });
    }

    /** @return Builder<WarrantyItem> */
    private function unscopedItems(): Builder
    {
        return WarrantyItem::query()->withoutGlobalScope(StaffBranchScope::class);
    }
}
