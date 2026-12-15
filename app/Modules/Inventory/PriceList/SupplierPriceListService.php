<?php

namespace App\Modules\Inventory\PriceList;

use App\Modules\Inventory\Models\SparePart;
use App\Modules\Inventory\Services\PriceUpdate;
use App\Modules\Users\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Simpan hasil pratinjau daftar harga supplier (CR-UJI-31) dalam satu transaksi. Rencana dihitung
 * ulang dari katalog saat ini (bukan dari pratinjau lama). Semua harga lewat PriceUpdate, jadi
 * riwayat harga mencatat sumber "import" dan akun yang menyimpan. Stok tidak disentuh.
 */
final class SupplierPriceListService
{
    public function __construct(
        private readonly SupplierPriceListPlan $plan,
        private readonly PriceUpdate $prices,
    ) {}

    /**
     * @param  list<array<string, mixed>>  $rows
     * @param  array<string, string>  $decisions  kunci baris baru → new | link | skip
     * @param  array<string, string>  $picks  barang dobel → kunci baris yang harganya dipakai
     * @return array{updated: int, linked: int, created: int, skipped: int}
     */
    public function apply(array $rows, array $decisions, User $actor, array $picks = []): array
    {
        return DB::transaction(function () use ($rows, $decisions, $actor, $picks) {
            $plan = $this->plan->build($rows, $picks);
            $result = ['updated' => 0, 'linked' => 0, 'created' => 0, 'skipped' => 0];

            $parts = SparePart::query()->whereIn('id', array_column($plan['changed'], 'part_id'))->lockForUpdate()->get()->keyBy('id');
            foreach ($plan['changed'] as $change) {
                $part = $parts->get($change['part_id']);
                if ($part !== null && $this->prices->apply($part, SupplierPriceListPlan::target($part, $change['prices']), $actor, PriceUpdate::SOURCE_IMPORT)) {
                    $result['updated']++;
                }
            }

            // Barang dobel: ingat sheet yang dipakai + harga tiap sheet, untuk dibandingkan dengan file berikutnya.
            foreach ($plan['memories'] as $partId => $memory) {
                SparePart::query()->whereKey($partId)->update(['price_list_doubles' => json_encode($memory)]);
            }

            foreach ($plan['new'] as $row) {
                $decision = $decisions[$row['key']] ?? $row['default'];

                if ($decision === SupplierPriceListPlan::DECISION_LINK && $row['suggestion'] !== null) {
                    $part = SparePart::query()->lockForUpdate()->find($row['suggestion']['id']);
                    if ($part === null) {
                        $result['skipped']++;

                        continue;
                    }
                    $part->forceFill(['price_list_key' => $row['key']])->save();
                    $this->prices->apply($part, SupplierPriceListPlan::target($part, $row['prices']), $actor, PriceUpdate::SOURCE_IMPORT);
                    $result['linked']++;

                    continue;
                }

                $nameTaken = SparePart::query()->where('name', $row['full'])->exists();
                if ($decision !== SupplierPriceListPlan::DECISION_NEW || $row['category_id'] === null || $nameTaken) {
                    $result['skipped']++;

                    continue;
                }

                $part = new SparePart;
                $part->forceFill([
                    'spare_part_category_id' => $row['category_id'],
                    'name' => $row['full'],
                    'variant' => $row['variant'],
                    'price_list_key' => $row['key'],
                    'is_active' => true,
                ])->save();
                $this->prices->apply($part, $row['prices'], $actor, PriceUpdate::SOURCE_IMPORT);
                $result['created']++;
            }

            return $result;
        });
    }
}
