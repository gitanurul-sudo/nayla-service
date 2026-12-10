<?php

namespace App\Modules\Inventory\Services;

use App\Modules\Inventory\Models\SparePart;
use App\Modules\Inventory\Models\SparePartPriceChange;
use App\Modules\Users\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Satu-satunya jalur ubah harga katalog (CR-UJI-9). Hanya kunci SparePart::PRICE_FIELDS yang
 * diberikan yang diubah; null = harga dikosongkan. Bila ada yang berubah: kolom harga +
 * prices_updated_at/by diperbarui dan satu baris riwayat ditulis, dalam satu transaksi.
 */
final class PriceUpdate
{
    public const SOURCE_MANUAL = 'manual';

    public const SOURCE_IMPORT = 'import';

    /** Stok Masuk: harga beli baru = modal katalog (CR-UJI-11). */
    public const SOURCE_PURCHASE = 'purchase';

    /**
     * @param  array<string, int|null>  $prices
     * @return bool ada harga yang berubah
     */
    public function apply(SparePart $part, array $prices, ?User $actor, string $source = self::SOURCE_MANUAL): bool
    {
        $changes = [];
        foreach (array_intersect_key($prices, array_flip(SparePart::PRICE_FIELDS)) as $field => $value) {
            $value = $value === null ? null : max(0, (int) $value);
            if ($part->getAttribute($field) !== $value) {
                $changes[$field] = $value;
            }
        }

        if ($changes === []) {
            return false;
        }

        DB::transaction(function () use ($part, $changes, $actor, $source) {
            $part->forceFill($changes + ['prices_updated_at' => now(), 'prices_updated_by' => $actor?->getKey()])->save();

            $history = new SparePartPriceChange;
            $history->forceFill([
                'spare_part_id' => $part->getKey(),
                'cost_price' => $part->cost_price,
                'shop_price' => $part->shop_price,
                'install_price' => $part->install_price,
                'install_price_min' => $part->install_price_min,
                'source' => $source,
                'changed_by' => $actor?->getKey(),
            ])->save();
        });

        return true;
    }
}
