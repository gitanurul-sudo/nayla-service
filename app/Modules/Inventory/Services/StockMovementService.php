<?php

namespace App\Modules\Inventory\Services;

use App\Modules\Inventory\Enums\StockMovementType;
use App\Modules\Inventory\Models\SparePart;
use App\Modules\Inventory\Models\StockBalance;
use App\Modules\Inventory\Models\StockMovement;
use App\Modules\Users\Models\User;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Satu-satunya jalur ubah stok (SRS §2.3; §14.4.5, §14.4.6; FR-ADM-INV-02/06).
 *
 * - Cabang dari konteks tepercaya (BelongsToBranch), bukan input.
 * - Saldo dikunci lockForUpdate; stok tidak boleh minus.
 * - submission_token: klik ganda tidak mencatat dua kali (idempoten).
 * - Stok awal hanya sekali per sparepart per cabang; setelahnya pakai penyesuaian beralasan.
 */
class StockMovementService
{
    public function record(SparePart $part, StockMovementType $type, int $quantity, ?string $reason, User $admin, string $token): StockMovement
    {
        if ($quantity < 1) {
            throw ValidationException::withMessages(['quantity' => 'Jumlah minimal 1.']);
        }

        if ($type->requiresReason() && trim((string) $reason) === '') {
            throw ValidationException::withMessages(['reason' => 'Alasan penyesuaian wajib diisi.']);
        }

        return DB::transaction(function () use ($part, $type, $quantity, $reason, $admin, $token) {
            $existing = StockMovement::query()->where('submission_token', $token)->first();
            if ($existing !== null) {
                return $existing;
            }

            $balance = $this->lockBalance($part);

            if ($type === StockMovementType::StokAwal && $part->movements()->exists()) {
                throw ValidationException::withMessages(['type' => 'Stok awal sudah pernah dicatat di cabang ini. Gunakan penyesuaian.']);
            }

            $after = $balance->available + ($type->sign() * $quantity);
            if ($after < 0) {
                throw ValidationException::withMessages(['quantity' => "Stok tidak cukup. Stok tersedia {$balance->available} pcs."]);
            }

            $balance->forceFill(['available' => $after])->save();

            return StockMovement::query()->create([
                'spare_part_id' => $part->getKey(),
                'type' => $type,
                'quantity' => $type->sign() * $quantity,
                'balance_after' => $after,
                'reason' => $reason !== null && trim($reason) !== '' ? trim($reason) : null,
                'created_by' => $admin->getKey(),
                'submission_token' => $token,
            ]);
        });
    }

    private function lockBalance(SparePart $part): StockBalance
    {
        $balance = StockBalance::query()->where('spare_part_id', $part->getKey())->lockForUpdate()->first();

        if ($balance !== null) {
            return $balance;
        }

        try {
            return StockBalance::query()->create(['spare_part_id' => $part->getKey()]);
        } catch (UniqueConstraintViolationException) {
            return StockBalance::query()->where('spare_part_id', $part->getKey())->lockForUpdate()->firstOrFail();
        }
    }
}
