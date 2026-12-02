<?php

namespace App\Modules\Repairs\Services;

use App\Modules\Inventory\Models\SparePart;
use App\Modules\Inventory\Services\StockMovementService;
use App\Modules\Orders\Enums\ServiceStatus;
use App\Modules\Orders\Models\Order;
use App\Modules\Repairs\Models\PartReturn;
use App\Modules\Repairs\Models\PartUsage;
use App\Modules\Users\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Pemakaian & pengembalian sparepart (§14.4.4 DEC-29, §14.4.5; AT-13/28/29/30/32; keputusan 4a).
 *
 * - Pemakaian hanya saat Dalam Perbaikan (FR-TEK-ANT-10): setelah persetujuan pelanggan tercatat.
 * - Pesanan dikunci; satu batch_token = satu kali simpan (klik ganda tidak menggandakan).
 * - Saldo dikunci urut spare_part_id (lewat StockMovementService); stok tidak bisa minus.
 * - Pengembalian oleh Admin, merujuk pemakaian awal; jumlah ≤ sisa yang belum dikembalikan.
 */
class PartUsageService
{
    public function __construct(private readonly StockMovementService $stock) {}

    /**
     * @param  list<array{spare_part_id: int, quantity: int}>  $items
     * @return Collection<int, PartUsage>
     */
    public function record(Order $order, array $items, User $actor, string $batchToken): Collection
    {
        if ($items === []) {
            throw ValidationException::withMessages(['items' => 'Isi minimal satu sparepart.']);
        }

        usort($items, fn (array $a, array $b) => $a['spare_part_id'] <=> $b['spare_part_id']);

        return DB::transaction(function () use ($order, $items, $actor, $batchToken) {
            $order = Order::query()->whereKey($order->getKey())->lockForUpdate()->firstOrFail();

            $existing = PartUsage::query()->where('order_id', $order->getKey())->where('batch_token', $batchToken)->get();
            if ($existing->isNotEmpty()) {
                return $existing;
            }

            if ($order->service_status !== ServiceStatus::DalamPerbaikan) {
                throw ValidationException::withMessages(['items' => 'Pemakaian sparepart hanya bisa dicatat saat pesanan Dalam Perbaikan.']);
            }

            $parts = SparePart::query()->active()->whereKey(array_column($items, 'spare_part_id'))->get()->keyBy('id');
            if ($parts->count() !== count($items)) {
                throw ValidationException::withMessages(['items' => 'Ada sparepart yang nonaktif atau tidak ditemukan.']);
            }

            return collect($items)->map(function (array $item) use ($order, $parts, $actor, $batchToken) {
                $part = $parts[$item['spare_part_id']];

                try {
                    $movement = $this->stock->recordUsage($part, $item['quantity'], 'Nota '.$order->order_number, $actor, (string) Str::uuid());
                } catch (ValidationException $e) {
                    throw ValidationException::withMessages(['items' => $part->name.': '.collect($e->errors())->flatten()->first()]);
                }

                return PartUsage::query()->create([
                    'order_id' => $order->getKey(),
                    'spare_part_id' => $part->getKey(),
                    'quantity' => $item['quantity'],
                    'unit_cost' => $movement->unit_cost,
                    'stock_movement_id' => $movement->getKey(),
                    'batch_token' => $batchToken,
                    'created_by' => $actor->getKey(),
                ]);
            });
        });
    }

    public function returnPart(Order $order, PartUsage $usage, int $quantity, bool $toDamaged, string $reason, User $admin, string $token): PartReturn
    {
        $reason = trim($reason);

        if ($quantity < 1) {
            throw ValidationException::withMessages(['quantity' => 'Jumlah minimal 1.']);
        }

        if ($reason === '') {
            throw ValidationException::withMessages(['reason' => 'Alasan pengembalian wajib diisi.']);
        }

        return DB::transaction(function () use ($order, $usage, $quantity, $toDamaged, $reason, $admin, $token) {
            $existing = PartReturn::query()->where('submission_token', $token)->first();
            if ($existing !== null) {
                return $existing;
            }

            $usage = PartUsage::query()->whereKey($usage->getKey())->where('order_id', $order->getKey())->lockForUpdate()->firstOrFail();

            if ($quantity > $usage->netQuantity()) {
                throw ValidationException::withMessages(['quantity' => "Maksimal {$usage->netQuantity()} pcs yang bisa dikembalikan dari pemakaian ini."]);
            }

            $movement = $this->stock->recordReturn(
                $usage->sparePart()->firstOrFail(),
                $quantity,
                $toDamaged,
                $reason.' (nota '.$order->order_number.')',
                (int) $usage->stock_movement_id,
                $admin,
                (string) Str::uuid(),
            );

            $usage->forceFill(['returned_quantity' => $usage->returned_quantity + $quantity])->save();

            return PartReturn::query()->create([
                'part_usage_id' => $usage->getKey(),
                'quantity' => $quantity,
                'to_damaged' => $toDamaged,
                'reason' => $reason,
                'stock_movement_id' => $movement->getKey(),
                'submission_token' => $token,
                'created_by' => $admin->getKey(),
            ]);
        });
    }
}
