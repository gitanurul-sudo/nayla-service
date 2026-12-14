<?php

namespace App\Modules\Purchases\Services;

use App\Modules\Purchases\Models\Purchase;
use App\Modules\Users\Models\User;
use App\Support\Branches\Branch;
use App\Support\Branches\OwnerBranchContext;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Ramsey\Uuid\Uuid;

/**
 * Stok masuk Owner dibagi ke beberapa toko sekaligus (CR-UJI-32). Tiap toko mendapat catatan Stok
 * Masuk sendiri (PurchaseService di dalam OwnerBranchContext::act), jadi riwayat, stok per toko dan
 * modal katalog sama dengan stok masuk biasa. Semua toko tersimpan utuh atau tidak sama sekali.
 * Idempoten: token per toko diturunkan dari token form (klik ganda tidak menggandakan stok).
 */
final class SplitStockInService
{
    public function __construct(
        private readonly PurchaseService $purchases,
        private readonly OwnerBranchContext $owner,
    ) {}

    /**
     * @param  list<array{spare_part_id: int, unit_cost: int, split: array<int, int>}>  $items
     * @return array<string, int> kode toko → jumlah pcs yang masuk
     */
    public function record(?int $supplierId, ?string $supplierInvoice, CarbonImmutable $purchasedOn, array $items, ?string $note, User $owner, string $token): array
    {
        $branchIds = array_unique(array_merge(...array_map(fn (array $item) => array_keys(array_filter($item['split'])), $items)));
        $branches = Branch::query()->where('is_active', true)->whereKey($branchIds)->orderBy('code')->get();
        if ($branches->count() !== count($branchIds)) {
            throw ValidationException::withMessages(['items' => 'Ada toko yang tidak aktif atau tidak ditemukan.']);
        }

        return DB::transaction(function () use ($branches, $supplierId, $supplierInvoice, $purchasedOn, $items, $note, $owner, $token) {
            $summary = [];
            foreach ($branches as $branch) {
                $lines = [];
                foreach ($items as $item) {
                    $quantity = $item['split'][$branch->id] ?? 0;
                    if ($quantity > 0) {
                        $lines[] = ['spare_part_id' => $item['spare_part_id'], 'quantity' => $quantity, 'unit_cost' => $item['unit_cost']];
                    }
                }

                $this->owner->act($branch, fn (): Purchase => $this->purchases->record(
                    $supplierId, null, $supplierInvoice, $purchasedOn, $lines, $note, $owner,
                    Uuid::uuid5($token, 'branch-'.$branch->id)->toString(),
                ));
                $summary[$branch->code] = array_sum(array_column($lines, 'quantity'));
            }

            return $summary;
        });
    }
}
