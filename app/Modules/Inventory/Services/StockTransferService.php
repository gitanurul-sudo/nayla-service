<?php

namespace App\Modules\Inventory\Services;

use App\Modules\Inventory\Enums\StockMovementType;
use App\Modules\Inventory\Enums\TransferStatus;
use App\Modules\Inventory\Models\SparePart;
use App\Modules\Inventory\Models\StockTransfer;
use App\Modules\Inventory\Models\StockTransferItem;
use App\Modules\Inventory\Queries\TransferBoard;
use App\Modules\Users\Models\User;
use App\Support\Audit\SecurityAudit;
use App\Support\Branches\Branch;
use App\Support\Branches\TrustedBranchResolver;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Transfer stok antar cabang (Slice 9A; OD-06 FINAL: kirim → dalam perjalanan → terima / batal).
 *
 * - Kirim (cabang pengirim): stok tersedia pengirim langsung berkurang (TransferKeluar), unit_cost =
 *   harga modal terakhir pengirim. Satu kirim boleh ke banyak tujuan ("Bagi stok").
 * - Terima (cabang penerima): stok tersedia penerima bertambah (TransferMasuk), harga modal terakhir
 *   penerima = unit_cost (keputusan 2a).
 * - Batal (cabang pengirim, sebelum diterima): stok kembali ke pengirim (TransferBatal), alasan wajib.
 * Tiap Admin hanya mengubah stok cabangnya sendiri (mutasi ditulis di cabang staf yang login).
 * Idempoten: batch_token (kirim) dan lockForUpdate + cek status (terima/batal).
 */
class StockTransferService
{
    public function __construct(
        private readonly StockMovementService $stock,
        private readonly TransferBoard $board,
        private readonly TrustedBranchResolver $branches,
        private readonly SecurityAudit $audit,
    ) {}

    /**
     * @param  list<array{to_branch_id: int, spare_part_id: int, quantity: int}>  $lines
     * @return Collection<int, StockTransfer>
     */
    public function send(array $lines, ?string $note, User $admin, string $batchToken): Collection
    {
        return DB::transaction(function () use ($lines, $note, $admin, $batchToken) {
            $ownBranch = $this->branches->forWrite();
            $existing = $this->board->outgoing()->where('batch_token', $batchToken)->get();
            if ($existing->isNotEmpty()) {
                return $existing;
            }

            $activeTargets = Branch::query()->active()->where('id', '!=', $ownBranch)->pluck('id')->map(fn ($id) => (int) $id)->all();
            $grouped = [];
            foreach ($lines as $line) {
                if (! in_array((int) $line['to_branch_id'], $activeTargets, true)) {
                    throw ValidationException::withMessages(['lines' => 'Cabang tujuan harus cabang aktif lain.']);
                }
                $grouped[(int) $line['to_branch_id']][(int) $line['spare_part_id']] = ($grouped[(int) $line['to_branch_id']][(int) $line['spare_part_id']] ?? 0) + (int) $line['quantity'];
            }
            if ($grouped === []) {
                throw ValidationException::withMessages(['lines' => 'Isi minimal satu baris kiriman.']);
            }

            $parts = SparePart::query()->whereIn('id', collect($grouped)->flatMap(fn ($items) => array_keys($items))->unique()->all())
                ->where('is_active', true)->get()->keyBy('id');

            $transfers = collect();
            foreach ($grouped as $toBranch => $items) {
                $transfer = new StockTransfer([
                    'to_branch_id' => $toBranch, 'note' => $this->text($note), 'batch_token' => $batchToken, 'sent_by' => $admin->getKey(),
                ]);
                $transfer->forceFill(['from_branch_id' => $ownBranch, 'status' => TransferStatus::DalamPerjalanan])->save();

                foreach ($items as $partId => $quantity) {
                    $part = $parts->get($partId) ?? throw ValidationException::withMessages(['lines' => 'Sparepart tidak ditemukan atau nonaktif.']);
                    $movement = $this->stock->recordTransfer($part, StockMovementType::TransferKeluar, $quantity,
                        "Transfer #{$transfer->id} ke cabang lain", $admin, (string) Str::uuid());

                    $item = new StockTransferItem([
                        'spare_part_id' => $partId, 'quantity' => $quantity, 'unit_cost' => $movement->unit_cost, 'send_movement_id' => $movement->getKey(),
                    ]);
                    $item->setAttribute('stock_transfer_id', $transfer->getKey());
                    $item->save();
                }

                $this->audit->record('stock_transfer.sent', 'stock_transfer', (int) $transfer->getKey(), $ownBranch, $admin);
                $transfers->push($transfer);
            }

            return $transfers;
        });
    }

    public function receive(int $transferId, User $admin): StockTransfer
    {
        return DB::transaction(function () use ($transferId, $admin) {
            $transfer = $this->board->incoming()->whereKey($transferId)->lockForUpdate()->first() ?? abort(404);

            if ($transfer->status !== TransferStatus::DalamPerjalanan) {
                throw ValidationException::withMessages(['transfer' => 'Transfer ini sudah '.mb_strtolower($transfer->status->label()).'.']);
            }

            foreach ($transfer->items()->with('sparePart')->get() as $item) {
                $movement = $this->stock->recordTransfer($item->sparePart, StockMovementType::TransferMasuk, $item->quantity,
                    "Terima transfer #{$transfer->id}", $admin, (string) Str::uuid(), $item->unit_cost, $item->send_movement_id);
                $item->forceFill(['receive_movement_id' => $movement->getKey()])->save();
            }

            $transfer->forceFill(['status' => TransferStatus::Diterima, 'received_by' => $admin->getKey(), 'received_at' => now()])->save();
            $this->audit->record('stock_transfer.received', 'stock_transfer', (int) $transfer->getKey(), $this->branches->forWrite(), $admin);

            return $transfer;
        });
    }

    public function cancel(int $transferId, string $reason, User $admin): StockTransfer
    {
        $reason = trim($reason);
        if ($reason === '') {
            throw ValidationException::withMessages(['cancel_reason' => 'Alasan pembatalan wajib diisi.']);
        }

        return DB::transaction(function () use ($transferId, $reason, $admin) {
            // Hanya cabang pengirim yang bisa membatalkan.
            $transfer = $this->board->outgoing()->whereKey($transferId)->lockForUpdate()->first() ?? abort(404);

            if ($transfer->status !== TransferStatus::DalamPerjalanan) {
                throw ValidationException::withMessages(['transfer' => 'Transfer ini sudah '.mb_strtolower($transfer->status->label()).'.']);
            }

            foreach ($transfer->items()->with('sparePart')->get() as $item) {
                $movement = $this->stock->recordTransfer($item->sparePart, StockMovementType::TransferBatal, $item->quantity,
                    "Batal transfer #{$transfer->id}: {$reason}", $admin, (string) Str::uuid(), $item->unit_cost, $item->send_movement_id);
                $item->forceFill(['cancel_movement_id' => $movement->getKey()])->save();
            }

            $transfer->forceFill([
                'status' => TransferStatus::Dibatalkan, 'cancelled_by' => $admin->getKey(), 'cancelled_at' => now(), 'cancel_reason' => mb_substr($reason, 0, StockTransfer::NOTE_MAX),
            ])->save();
            $this->audit->record('stock_transfer.cancelled', 'stock_transfer', (int) $transfer->getKey(), $this->branches->forWrite(), $admin);

            return $transfer;
        });
    }

    private function text(?string $value): ?string
    {
        return $value !== null && trim($value) !== '' ? mb_substr(trim($value), 0, StockTransfer::NOTE_MAX) : null;
    }
}
