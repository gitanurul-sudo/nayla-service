<?php

namespace App\Modules\Purchases\Services;

use App\Modules\Inventory\Enums\StockMovementType;
use App\Modules\Inventory\Models\SparePart;
use App\Modules\Inventory\Services\StockMovementService;
use App\Modules\Purchases\Enums\ReturnResult;
use App\Modules\Purchases\Enums\ReturnSource;
use App\Modules\Purchases\Models\Supplier;
use App\Modules\Purchases\Models\SupplierReturn;
use App\Modules\Purchases\Models\SupplierReturnOutcome;
use App\Modules\Users\Models\User;
use App\Support\Audit\SecurityAudit;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Ramsey\Uuid\Uuid;

/**
 * Retur ke supplier (§16.9; §16.16 #13; keputusan 7-1b, 7-2a).
 *
 * - Kirim: barang keluar dari stok rusak atau stok tersedia (terpisah dari stok tersedia selama
 *   menunggu jawaban). Saldo tidak boleh minus (dijaga StockMovementService).
 * - Jawaban supplier boleh dipecah per jumlah, total ≤ jumlah dikirim:
 *   tukar → stok tersedia +; potong nota / uang kembali → nominal dicatat; ditolak → kembali ke
 *   saldo asal.
 * - Idempoten (submission_token) & retur dikunci saat mencatat jawaban.
 */
class SupplierReturnService
{
    public const AUDIT_SENT = 'supplier_return.sent';

    public const AUDIT_RESOLVED = 'supplier_return.resolved';

    public function __construct(
        private readonly StockMovementService $stock,
        private readonly SecurityAudit $audit,
    ) {}

    public function send(int $supplierId, int $sparePartId, ReturnSource $source, int $quantity, string $reason, CarbonImmutable $sentOn, User $admin, string $token): SupplierReturn
    {
        $reason = trim($reason);
        if ($reason === '') {
            throw ValidationException::withMessages(['reason' => 'Alasan retur wajib diisi.']);
        }

        self::assertNotFuture($sentOn, 'sent_on');

        return DB::transaction(function () use ($supplierId, $sparePartId, $source, $quantity, $reason, $sentOn, $admin, $token) {
            $existing = SupplierReturn::query()->where('submission_token', $token)->first();
            if ($existing !== null) {
                return $existing;
            }

            if (! Supplier::query()->active()->whereKey($supplierId)->exists()) {
                throw ValidationException::withMessages(['supplier_id' => 'Supplier tidak aktif atau tidak ditemukan.']);
            }

            $part = SparePart::query()->find($sparePartId);
            if ($part === null) {
                throw ValidationException::withMessages(['spare_part_id' => 'Sparepart tidak ditemukan.']);
            }

            $movement = $this->stock->recordSupplierReturn($part, $source->sendMovement(), $quantity, 'Retur ke supplier: '.$reason, $admin, (string) Str::uuid());

            $return = SupplierReturn::query()->create([
                'supplier_id' => $supplierId,
                'spare_part_id' => $part->getKey(),
                'source' => $source,
                'quantity' => $quantity,
                'reason' => $reason,
                'sent_on' => $sentOn->toDateString(),
                'stock_movement_id' => $movement->getKey(),
                'created_by' => $admin->getKey(),
                'submission_token' => $token,
            ]);

            $this->audit->record(self::AUDIT_SENT, 'supplier_return', (int) $return->getKey(), (int) $return->branch_id, $admin);

            return $return;
        });
    }

    /**
     * Beberapa barang sekaligus (CR-UJI-13), boleh beda supplier: satu transaksi — gagal satu baris,
     * tidak ada yang tersimpan. Token per baris diturunkan dari token form (kirim ulang aman).
     *
     * @param  list<array{supplier_id: int, spare_part_id: int, source: ReturnSource, quantity: int, reason: string}>  $items
     * @return list<SupplierReturn>
     */
    public function sendMany(array $items, CarbonImmutable $sentOn, User $admin, string $token): array
    {
        return DB::transaction(function () use ($items, $sentOn, $admin, $token) {
            $returns = [];
            foreach ($items as $index => $item) {
                try {
                    $returns[] = $this->send(
                        $item['supplier_id'], $item['spare_part_id'], $item['source'], $item['quantity'], $item['reason'],
                        $sentOn, $admin, Uuid::uuid5($token, 'row-'.$index)->toString(),
                    );
                } catch (ValidationException $e) {
                    $first = collect($e->errors())->flatten()->first();
                    throw ValidationException::withMessages(['items' => 'Baris '.($index + 1).': '.$first]);
                }
            }

            return $returns;
        });
    }

    public function resolve(SupplierReturn $return, ReturnResult $result, int $quantity, ?int $amount, ?string $note, CarbonImmutable $resolvedOn, User $admin, string $token): SupplierReturnOutcome
    {
        $note = $note !== null && trim($note) !== '' ? trim($note) : null;

        if ($quantity < 1) {
            throw ValidationException::withMessages(['quantity' => 'Jumlah minimal 1.']);
        }

        if ($result->hasAmount() && ($amount === null || $amount < 0)) {
            throw ValidationException::withMessages(['amount' => 'Nominal wajib diisi untuk '.mb_strtolower($result->label()).'.']);
        }

        if ($result === ReturnResult::Ditolak && $note === null) {
            throw ValidationException::withMessages(['note' => 'Alasan penolakan supplier wajib diisi.']);
        }

        self::assertNotFuture($resolvedOn, 'resolved_on');

        return DB::transaction(function () use ($return, $result, $quantity, $amount, $note, $resolvedOn, $admin, $token) {
            // Kunci dulu, lalu jumlahkan dengan baca terkunci (Slice 11B; lihat PaymentService).
            $return = SupplierReturn::query()->whereKey($return->getKey())->lockForUpdate()->firstOrFail();

            $existing = SupplierReturnOutcome::query()->where('submission_token', $token)->first();
            if ($existing !== null) {
                return $existing;
            }

            $pending = $return->quantity - (int) $return->outcomes()->sharedLock()->sum('quantity');

            if ($quantity > $pending) {
                throw ValidationException::withMessages(['quantity' => "Melebihi sisa retur yang menunggu jawaban ({$pending} pcs)."]);
            }

            $type = match ($result) {
                ReturnResult::Tukar => StockMovementType::ReturTukar,
                ReturnResult::Ditolak => $return->source->rejectMovement(),
                default => null,
            };

            $movementId = null;
            if ($type !== null) {
                $part = SparePart::query()->findOrFail($return->spare_part_id);
                $movementId = $this->stock->recordSupplierReturn(
                    $part, $type, $quantity, $result->label().' (retur #'.$return->getKey().')'.($note ? ': '.$note : ''),
                    $admin, (string) Str::uuid(), (int) $return->stock_movement_id,
                )->getKey();
            }

            $outcome = SupplierReturnOutcome::query()->create([
                'supplier_return_id' => $return->getKey(),
                'result' => $result,
                'quantity' => $quantity,
                'amount' => $result->hasAmount() ? $amount : null,
                'note' => $note,
                'resolved_on' => $resolvedOn->toDateString(),
                'stock_movement_id' => $movementId,
                'created_by' => $admin->getKey(),
                'submission_token' => $token,
            ]);

            $this->audit->record(self::AUDIT_RESOLVED, 'supplier_return', (int) $return->getKey(), (int) $return->branch_id, $admin);

            return $outcome;
        });
    }

    private static function assertNotFuture(CarbonImmutable $date, string $field): void
    {
        if ($date->toDateString() > CarbonImmutable::now(config('orders.number_timezone'))->toDateString()) {
            throw ValidationException::withMessages([$field => 'Tanggal tidak boleh di masa depan.']);
        }
    }
}
