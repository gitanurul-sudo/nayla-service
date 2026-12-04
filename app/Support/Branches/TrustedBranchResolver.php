<?php

namespace App\Support\Branches;

use App\Support\Branches\Exceptions\CrossBranchWriteRejected;
use App\Support\Branches\Exceptions\PublicBranchUnavailable;
use App\Support\Branches\Exceptions\StaffBranchUnavailable;
use App\Support\Branches\Exceptions\SystemBranchUnavailable;
use Illuminate\Contracts\Auth\Factory as AuthFactory;

/**
 * Satu-satunya titik keputusan cabang untuk model ber-cabang (BelongsToBranch).
 * Dipakai oleh StaffBranchScope (baca), event model dan BranchScopedBuilder (tulis).
 *
 * Urutan konteks tepercaya:
 *   0. Owner sedang melihat satu cabang (OwnerBranchContext::run, Slice 10) → baca = cabang itu;
 *      tulis data ber-cabang DITOLAK, kecuali OwnerBranchContext::act() (kelola stok, Slice 13A).
 *   1. Sesi staf (guard web)  → StaffBranchContext. Bila konteks sistem juga
 *      aktif, keduanya wajib menunjuk cabang yang sama.
 *   2. Konteks sistem aktif   → SystemBranchContext (CLI/queue/terjadwal).
 *   3. Tanpa keduanya (guest):
 *      - baca  → DITOLAK; proses publik wajib memakai forPublicBranch().
 *      - tulis → PublicBranchContext (gagal tertutup bila 0 / >1 cabang aktif).
 *
 * branch_id yang sudah terisi TIDAK pernah dianggap bukti otorisasi: nilainya
 * selalu dibandingkan dengan cabang dari konteks di atas. Input request tidak
 * pernah dibaca.
 */
final class TrustedBranchResolver
{
    public function __construct(
        private readonly AuthFactory $auth,
        private readonly StaffBranchContext $staff,
        private readonly PublicBranchContext $public,
        private readonly SystemBranchContext $system,
        private readonly OwnerBranchContext $owner,
    ) {}

    /**
     * Cabang untuk membaca data lewat global scope.
     *
     * @throws StaffBranchUnavailable|SystemBranchUnavailable|CrossBranchWriteRejected
     */
    public function forRead(): int
    {
        if ($this->owner->isActive()) {
            return $this->owner->id();
        }

        if ($this->hasStaffSession()) {
            return $this->staffBranchId();
        }

        if ($this->system->isActive()) {
            return $this->system->id();
        }

        throw new StaffBranchUnavailable(StaffBranchUnavailable::NOT_AUTHENTICATED);
    }

    /**
     * Cabang untuk menulis data.
     *
     * @throws StaffBranchUnavailable|SystemBranchUnavailable|PublicBranchUnavailable|CrossBranchWriteRejected
     */
    public function forWrite(): int
    {
        if ($this->owner->isActive()) {
            // Hanya OwnerBranchContext::act() (stok, Slice 13A) yang boleh menulis.
            return $this->owner->isWritable() ? $this->owner->id() : throw new CrossBranchWriteRejected;
        }

        if ($this->hasStaffSession()) {
            return $this->staffBranchId();
        }

        if ($this->system->isActive()) {
            return $this->system->id();
        }

        return $this->public->id();
    }

    /**
     * Memvalidasi branch_id yang akan ditulis dan mengembalikan nilai yang sah.
     * null → diisi dari konteks; nilai lain → wajib sama dengan konteks.
     *
     * @throws StaffBranchUnavailable|SystemBranchUnavailable|PublicBranchUnavailable|CrossBranchWriteRejected
     */
    public function authorizeWrite(mixed $requestedBranchId): int
    {
        $trusted = $this->forWrite();

        if ($requestedBranchId !== null && (string) $requestedBranchId !== (string) $trusted) {
            throw new CrossBranchWriteRejected;
        }

        return $trusted;
    }

    /**
     * Cabang publik untuk forPublicBranch(), terlepas dari sesi staf.
     *
     * @throws PublicBranchUnavailable
     */
    public function forPublicRead(): int
    {
        return $this->public->id();
    }

    private function hasStaffSession(): bool
    {
        return $this->auth->guard('web')->check();
    }

    private function staffBranchId(): int
    {
        $branchId = $this->staff->id();

        if ($this->system->isActive() && $this->system->id() !== $branchId) {
            throw new CrossBranchWriteRejected;
        }

        return $branchId;
    }
}
