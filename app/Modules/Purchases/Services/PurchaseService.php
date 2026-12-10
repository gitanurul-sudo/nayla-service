<?php

namespace App\Modules\Purchases\Services;

use App\Modules\Inventory\Models\SparePart;
use App\Modules\Inventory\Services\PriceUpdate;
use App\Modules\Inventory\Services\StockMovementService;
use App\Modules\Orders\Models\Order;
use App\Modules\Purchases\Models\Purchase;
use App\Modules\Purchases\Models\Supplier;
use App\Modules\Users\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Catat pembelian (§14.4.3 DEC-28; AT-27, AT-36).
 *
 * - Satu transaksi: pembelian + baris + mutasi stok masuk tersimpan utuh atau tidak sama sekali.
 * - Idempoten lewat submission_token (klik ganda tidak menggandakan stok).
 * - Saldo dikunci urut spare_part_id agar dua pembelian bersamaan tidak deadlock.
 * - Harga modal terkini cabang = harga pembelian terakhir; snapshot lama tidak berubah.
 */
class PurchaseService
{
    public function __construct(
        private readonly StockMovementService $stock,
        private readonly PriceUpdate $prices,
    ) {}

    /**
     * @param  list<array{spare_part_id: int, quantity: int, unit_cost: int}>  $items
     */
    public function record(
        ?int $supplierId,
        ?string $orderNumber,
        ?string $supplierInvoice,
        CarbonImmutable $purchasedOn,
        array $items,
        ?string $note,
        User $admin,
        string $token,
    ): Purchase {
        if ($items === []) {
            throw ValidationException::withMessages(['items' => 'Isi minimal satu sparepart.']);
        }

        usort($items, fn (array $a, array $b) => $a['spare_part_id'] <=> $b['spare_part_id']);

        return DB::transaction(function () use ($supplierId, $orderNumber, $supplierInvoice, $purchasedOn, $items, $note, $admin, $token) {
            $existing = Purchase::query()->where('submission_token', $token)->first();
            if ($existing !== null) {
                return $existing;
            }

            if ($supplierId !== null && ! Supplier::query()->active()->whereKey($supplierId)->exists()) {
                throw ValidationException::withMessages(['supplier_id' => 'Supplier tidak aktif atau tidak ditemukan.']);
            }

            // Nota dicari di cabang login saja (scope cabang Order).
            $orderId = null;
            if ($orderNumber !== null) {
                $orderId = Order::query()->where('order_number', mb_strtoupper(trim($orderNumber)))->value('id');
                if ($orderId === null) {
                    throw ValidationException::withMessages(['order_number' => 'Nomor nota tidak ditemukan di cabang ini.']);
                }
            }

            $parts = SparePart::query()->active()->whereKey(array_column($items, 'spare_part_id'))->get()->keyBy('id');
            if ($parts->count() !== count($items)) {
                throw ValidationException::withMessages(['items' => 'Ada sparepart yang nonaktif atau tidak ditemukan.']);
            }

            $purchase = Purchase::query()->create([
                'supplier_id' => $supplierId,
                'order_id' => $orderId,
                'supplier_invoice' => $supplierInvoice,
                'purchased_on' => $purchasedOn->toDateString(),
                'total' => array_sum(array_map(fn (array $item) => $item['quantity'] * $item['unit_cost'], $items)),
                'note' => $note,
                'created_by' => $admin->getKey(),
                'submission_token' => $token,
            ]);

            foreach ($items as $item) {
                $movement = $this->stock->recordPurchase(
                    $parts[$item['spare_part_id']],
                    $item['quantity'],
                    $item['unit_cost'],
                    $admin,
                    (string) Str::uuid(),
                );

                $purchase->items()->create($item + ['stock_movement_id' => $movement->getKey()]);

                // CR-UJI-11: harga beli baru = modal katalog (berlaku semua toko). Nota bertanggal
                // mundur tidak menimpa harga yang diubah setelah tanggal itu.
                $part = $parts[$item['spare_part_id']];
                $changedOn = $part->prices_updated_at?->copy()->setTimezone(config('orders.number_timezone'))->toDateString();
                if ($changedOn === null || $purchasedOn->toDateString() >= $changedOn) {
                    $this->prices->apply($part, ['cost_price' => $item['unit_cost']], $admin, PriceUpdate::SOURCE_PURCHASE);
                }
            }

            return $purchase;
        });
    }
}
