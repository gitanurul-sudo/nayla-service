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
 * Satu-satunya jalur ubah stok (SRS §2.3; §14.4.3–§14.4.6; FR-ADM-INV-02/03/06; OD-17).
 *
 * - Cabang dari konteks tepercaya (BelongsToBranch), bukan input.
 * - Saldo dikunci lockForUpdate; saldo tersedia dan saldo rusak tidak boleh minus.
 * - submission_token: klik ganda tidak mencatat dua kali (idempoten).
 * - Stok awal hanya sekali per sparepart per cabang; setelahnya pakai penyesuaian beralasan.
 * - Pembelian memperbarui harga modal terkini cabang (DEC-28); unit_cost di mutasi = snapshot.
 */
class StockMovementService
{
    public function record(SparePart $part, StockMovementType $type, int $quantity, ?string $reason, User $actor, string $token): StockMovement
    {
        return DB::transaction(fn () => $this->apply($part, $type, $quantity, $reason, $actor, $token));
    }

    /**
     * Stok masuk dari pembelian. Wajib dipanggil di dalam transaksi pemanggil (Purchases), sehingga
     * pembelian + seluruh mutasinya tersimpan utuh atau tidak sama sekali.
     */
    public function recordPurchase(SparePart $part, int $quantity, int $unitCost, User $admin, string $token): StockMovement
    {
        $this->assertInTransaction();

        if ($unitCost < 0) {
            throw ValidationException::withMessages(['unit_cost' => 'Harga modal tidak boleh minus.']);
        }

        return $this->apply($part, StockMovementType::Pembelian, $quantity, null, $admin, $token, $unitCost);
    }

    /**
     * Stok awal dari import file (Slice 13B). Harga modal opsional; bila diisi menjadi harga modal
     * terkini cabang. Wajib di dalam transaksi pemanggil (import utuh atau tidak sama sekali).
     */
    public function recordInitial(SparePart $part, int $quantity, ?int $unitCost, User $actor, string $token): StockMovement
    {
        $this->assertInTransaction();

        if ($unitCost !== null && $unitCost < 0) {
            throw ValidationException::withMessages(['unit_cost' => 'Harga modal tidak boleh minus.']);
        }

        return $this->apply($part, StockMovementType::StokAwal, $quantity, null, $actor, $token, $unitCost);
    }

    /**
     * Stok keluar karena dipakai di pesanan (§14.4.4; AT-13, AT-29, AT-30). unit_cost = snapshot
     * harga modal terkini cabang saat dipakai. Wajib di dalam transaksi pemanggil (Repairs).
     */
    public function recordUsage(SparePart $part, int $quantity, string $reason, User $actor, string $token): StockMovement
    {
        $this->assertInTransaction();

        return $this->apply($part, StockMovementType::Pemakaian, $quantity, $reason, $actor, $token);
    }

    /**
     * Pengembalian sparepart yang batal dipakai, merujuk mutasi pemakaian awal (AT-32). Masuk ke
     * stok tersedia, atau ke stok rusak bila barangnya rusak. Wajib di dalam transaksi pemanggil.
     */
    public function recordReturn(SparePart $part, int $quantity, bool $toDamaged, string $reason, int $usageMovementId, User $admin, string $token): StockMovement
    {
        $this->assertInTransaction();

        $type = $toDamaged ? StockMovementType::PengembalianRusak : StockMovementType::Pengembalian;

        return $this->apply($part, $type, $quantity, $reason, $admin, $token, null, $usageMovementId);
    }

    /**
     * Mutasi retur supplier (§16.9, Slice 7A): kirim (keluar dari saldo asal), tukar (masuk
     * tersedia), ditolak (kembali ke saldo asal). Wajib di dalam transaksi pemanggil (Purchases).
     */
    public function recordSupplierReturn(SparePart $part, StockMovementType $type, int $quantity, string $reason, User $admin, string $token, ?int $referenceId = null): StockMovement
    {
        $this->assertInTransaction();

        if (! in_array($type, [
            StockMovementType::ReturSupplier, StockMovementType::ReturSupplierRusak, StockMovementType::ReturTukar,
            StockMovementType::ReturDitolak, StockMovementType::ReturDitolakRusak,
        ], true)) {
            throw new \LogicException('Bukan jenis mutasi retur supplier.');
        }

        return $this->apply($part, $type, $quantity, $reason, $admin, $token, null, $referenceId);
    }

    /**
     * Mutasi transfer antar cabang (Slice 9A). Keluar: unit_cost = snapshot harga modal terakhir
     * pengirim. Masuk: harga modal terakhir penerima diganti unit_cost (keputusan 2a). Batal: kembali
     * ke stok tersedia pengirim. Cabang mutasi = cabang staf yang login. Wajib di dalam transaksi.
     */
    public function recordTransfer(SparePart $part, StockMovementType $type, int $quantity, string $reason, User $admin, string $token, ?int $unitCost = null, ?int $referenceId = null): StockMovement
    {
        $this->assertInTransaction();

        if (! in_array($type, [StockMovementType::TransferKeluar, StockMovementType::TransferMasuk, StockMovementType::TransferBatal], true)) {
            throw new \LogicException('Bukan jenis mutasi transfer.');
        }

        return $this->apply($part, $type, $quantity, $reason, $admin, $token, $unitCost, $referenceId);
    }

    private function assertInTransaction(): void
    {
        if (DB::transactionLevel() === 0) {
            throw new \LogicException('Mutasi ini wajib dipanggil di dalam transaksi.');
        }
    }

    private function apply(SparePart $part, StockMovementType $type, int $quantity, ?string $reason, User $actor, string $token, ?int $unitCost = null, ?int $referenceId = null): StockMovement
    {
        if ($quantity < 1) {
            throw ValidationException::withMessages(['quantity' => 'Jumlah minimal 1.']);
        }

        $reason = $reason !== null && trim($reason) !== '' ? trim($reason) : null;
        if ($type->requiresReason() && $reason === null) {
            throw ValidationException::withMessages(['reason' => 'Alasan wajib diisi.']);
        }

        $existing = StockMovement::query()->where('submission_token', $token)->first();
        if ($existing !== null) {
            return $existing;
        }

        $balance = $this->lockBalance($part);

        if ($type === StockMovementType::StokAwal && $part->movements()->exists()) {
            throw ValidationException::withMessages(['type' => 'Stok awal sudah pernah dicatat di cabang ini. Gunakan penyesuaian.']);
        }

        $available = $balance->available + ($type->availableSign() * $quantity);
        if ($available < 0) {
            throw ValidationException::withMessages(['quantity' => "Stok tidak cukup. Stok tersedia {$balance->available} pcs."]);
        }

        $damaged = $balance->damaged + ($type->damagedSign() * $quantity);
        if ($damaged < 0) {
            throw ValidationException::withMessages(['quantity' => "Stok rusak tidak cukup. Stok rusak {$balance->damaged} pcs."]);
        }

        if ($type === StockMovementType::Pemakaian || $type === StockMovementType::TransferKeluar) {
            $unitCost = $balance->last_cost;
        }

        $balance->forceFill(array_filter([
            'available' => $available,
            'damaged' => $damaged,
            'last_cost' => in_array($type, [StockMovementType::Pembelian, StockMovementType::TransferMasuk, StockMovementType::StokAwal], true) ? $unitCost : null,
        ], fn ($value) => $value !== null))->save();

        return StockMovement::query()->create([
            'spare_part_id' => $part->getKey(),
            'type' => $type,
            'quantity' => $type->availableSign() * $quantity,
            'balance_after' => $available,
            'damaged_quantity' => $type->damagedSign() * $quantity,
            'damaged_after' => $damaged,
            'unit_cost' => $unitCost,
            'reference_movement_id' => $referenceId,
            'reason' => $reason,
            'created_by' => $actor->getKey(),
            'submission_token' => $token,
        ]);
    }

    private function lockBalance(SparePart $part): StockBalance
    {
        // Slice 11B: kunci baris sparepart (selalu ada) dulu. Bila saldo cabang belum ada, dua mutasi
        // pertama yang bersamaan sama-sama memegang gap lock lalu saling menunggu saat insert (deadlock).
        SparePart::query()->whereKey($part->getKey())->lockForUpdate()->first();

        $balance = StockBalance::query()->where('spare_part_id', $part->getKey())->lockForUpdate()->first();

        if ($balance !== null) {
            return $balance;
        }

        try {
            // Savepoint: bentrok unik tidak membatalkan transaksi luar (mis. pembelian banyak item).
            return DB::transaction(fn () => StockBalance::query()->create(['spare_part_id' => $part->getKey()]));
        } catch (UniqueConstraintViolationException) {
            return StockBalance::query()->where('spare_part_id', $part->getKey())->lockForUpdate()->firstOrFail();
        }
    }
}
