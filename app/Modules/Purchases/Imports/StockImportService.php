<?php

namespace App\Modules\Purchases\Imports;

use App\Modules\Inventory\Models\DeviceModel;
use App\Modules\Inventory\Models\SparePart;
use App\Modules\Inventory\Services\PriceUpdate;
use App\Modules\Inventory\Services\StockMovementService;
use App\Modules\Purchases\Models\Purchase;
use App\Modules\Purchases\Services\PurchaseService;
use App\Modules\Users\Models\User;
use App\Support\Audit\SecurityAudit;
use App\Support\Branches\TrustedBranchResolver;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Ramsey\Uuid\Uuid;

/**
 * Simpan import stok (Slice 13B) dalam SATU transaksi: tipe HP baru, sparepart baru, lalu stok
 * (stok awal per baris atau satu pembelian bertanggal). Gagal di tengah → tidak ada yang tersimpan.
 * Cabang = konteks tepercaya (Admin: akun; Owner: toko yang dipilih). Token mutasi diturunkan dari
 * token import sehingga kirim ulang tidak menggandakan stok.
 */
final class StockImportService
{
    public function __construct(
        private readonly StockImportPlan $plan,
        private readonly StockMovementService $stock,
        private readonly PurchaseService $purchases,
        private readonly TrustedBranchResolver $branches,
        private readonly SecurityAudit $audit,
        private readonly PriceUpdate $prices,
    ) {}

    /**
     * @param  list<array{line: int, values: array<string, mixed>}>  $rawRows
     * @param  array{purchased_on?: ?string, supplier_id?: ?int, supplier_invoice?: ?string, note?: ?string}  $meta
     * @return array{summary: array<string, int>, purchase: ?Purchase}
     */
    public function import(array $rawRows, string $mode, array $meta, User $actor, string $token): array
    {
        $branchId = $this->branches->forWrite();

        return DB::transaction(function () use ($rawRows, $mode, $meta, $actor, $token, $branchId) {
            $plan = $this->plan->build($rawRows, $mode);
            if ($plan['error_count'] > 0) {
                throw ValidationException::withMessages(['file' => 'Data berubah sejak pratinjau dan sekarang ada baris error. Unggah ulang file.']);
            }

            $models = [];
            foreach (array_unique(array_merge([], ...array_column($plan['rows'], 'models'))) as $label) {
                [$brand, $name] = explode(' ', $label, 2);
                $models[mb_strtolower($label)] = DeviceModel::query()->firstOrCreate(['brand' => $brand, 'name' => $name])->getKey();
            }

            $purchaseItems = [];
            foreach ($plan['rows'] as $index => $row) {
                $part = $row['part_id'] === null
                    ? SparePart::query()->create([
                        'spare_part_category_id' => $row['category_id'],
                        'name' => $row['full_name'],
                        'variant' => $row['variant'],
                        'sku' => $row['sku'],
                        'min_stock' => $row['min_stock'],
                        'is_active' => true,
                    ])
                    : SparePart::query()->findOrFail($row['part_id']);

                if ($row['prices'] !== []) {
                    $this->prices->apply($part, $row['prices'], $actor, PriceUpdate::SOURCE_IMPORT);
                }

                $modelIds = array_map(fn (string $label) => $models[mb_strtolower($label)], $row['models']);
                if ($modelIds !== []) {
                    $part->deviceModels()->syncWithoutDetaching($modelIds);
                }

                if ($row['stock'] === 'initial') {
                    $this->stock->recordInitial($part, $row['quantity'], $row['unit_cost'], $actor, $this->childToken($token, $index));
                } elseif ($row['stock'] === 'purchase') {
                    $purchaseItems[] = ['spare_part_id' => (int) $part->getKey(), 'quantity' => $row['quantity'], 'unit_cost' => (int) $row['unit_cost']];
                }
            }

            $purchase = null;
            if ($mode === StockImportPlan::MODE_PURCHASE) {
                $purchase = $this->purchases->record(
                    $meta['supplier_id'] ?? null,
                    null,
                    $meta['supplier_invoice'] ?? null,
                    CarbonImmutable::parse((string) $meta['purchased_on']),
                    $purchaseItems,
                    $meta['note'] ?? 'Import dari file',
                    $actor,
                    $token,
                );
            }

            $this->audit->record('inventory.imported', $purchase ? 'purchase' : 'spare_part', (int) ($purchase?->getKey() ?? 0), $branchId, $actor);

            return ['summary' => $plan['summary'], 'purchase' => $purchase];
        });
    }

    private function childToken(string $token, int $index): string
    {
        return Uuid::uuid5($token, 'row-'.$index)->toString();
    }
}
