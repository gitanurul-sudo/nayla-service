<?php

namespace App\Modules\Warranties\Queries;

use App\Modules\Inventory\Models\SparePart;
use App\Modules\Orders\Models\Order;
use App\Modules\Repairs\Models\PartUsage;
use App\Modules\Warranties\Models\WarrantyItem;
use Illuminate\Support\Collection;

/** Data garansi untuk form serah terima, panel pesanan, dan form klaim (Slice 7B). */
final class WarrantyBoard
{
    /**
     * Baris pilihan garansi saat serah terima: sparepart terpakai bersih (default kategori) + jasa.
     *
     * @return list<array{key: string, spare_part_id: ?int, label: string, quantity: int, default: int}>
     */
    public function handoverRows(Order $order): array
    {
        $net = PartUsage::query()->where('order_id', $order->getKey())
            ->selectRaw('spare_part_id, sum(quantity - returned_quantity) as net')
            ->groupBy('spare_part_id')
            ->havingRaw('sum(quantity - returned_quantity) > 0')
            ->pluck('net', 'spare_part_id');

        $parts = SparePart::query()->whereKey($net->keys())->with('category:id,warranty_days')
            ->orderBy('name')->get(['id', 'name', 'spare_part_category_id']);

        $rows = $parts->map(fn (SparePart $part) => [
            'key' => 'part_'.$part->id,
            'spare_part_id' => (int) $part->id,
            'label' => $part->name,
            'quantity' => (int) $net[$part->id],
            'default' => (int) ($part->category?->warranty_days ?? 0),
        ])->values()->all();

        $rows[] = [
            'key' => 'jasa',
            'spare_part_id' => null,
            'label' => 'Jasa servis',
            'quantity' => 1,
            'default' => (int) config('warranties.service_days'),
        ];

        return $rows;
    }

    /**
     * Item garansi sebuah nota + hitungan klaim SEMUA cabang (Slice 9B, OD-09 3a). Nota asal wajib
     * sudah divalidasi pemanggil (nota cabang ini, atau lewat WarrantySourceLookup).
     *
     * @return Collection<int, WarrantyItem>
     */
    public function itemsFor(int $orderId): Collection
    {
        return app(CrossBranchWarranty::class)->items($orderId);
    }

    /** Klaim ke-N berikutnya untuk item ini, dihitung semua cabang (klaim tidak valid tidak dihitung). */
    public static function nextClaimNumber(WarrantyItem $item): int
    {
        return 1 + (int) ($item->counted_claims ?? CrossBranchWarranty::countedClaims((int) $item->getKey()));
    }
}
