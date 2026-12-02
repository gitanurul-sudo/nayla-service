<?php

namespace App\Support\Branches;

use App\Support\Branches\Exceptions\PublicBranchUnavailable;
use Illuminate\Database\Eloquent\Collection;

/**
 * Konteks cabang untuk proses publik Customer — form konsultasi dan tracking
 * (ADR-001 §7.3 B; OD-04).
 *
 * - Tepat satu cabang aktif → cabang itu dipakai otomatis.
 * - Lebih dari satu cabang aktif (OD-04 paket aktivasi, keputusan 1a): pelanggan memilih toko
 *   di form. Pilihan hanya diterima lewat select(), yang mencocokkan kode dengan daftar cabang
 *   AKTIF; nilai lain ditolak. Tanpa pilihan sah → gagal tertutup seperti sebelumnya.
 * - 0 cabang aktif → gagal tertutup.
 * - branch_id mentah dari input tidak pernah dibaca. Di-bind scoped (per request).
 */
final class PublicBranchContext
{
    private ?Branch $selected = null;

    /** @return Collection<int, Branch> */
    public function activeBranches(): Collection
    {
        return Branch::query()->active()->orderBy('code')->get(['id', 'code', 'name', 'address']);
    }

    /** Pelanggan memilih toko; hanya kode cabang aktif yang diterima. */
    public function select(string $code): ?Branch
    {
        $this->selected = Branch::query()->active()->where('code', $code)->first();

        return $this->selected;
    }

    /**
     * @throws PublicBranchUnavailable
     */
    public function branch(): Branch
    {
        if ($this->selected !== null) {
            return $this->selected;
        }

        // Dua baris cukup untuk membedakan "tepat satu" dari "lebih dari satu".
        $active = Branch::query()->active()->orderBy('id')->limit(2)->get();

        if ($active->count() !== 1) {
            throw new PublicBranchUnavailable($active->count());
        }

        return $active->first();
    }

    /**
     * @throws PublicBranchUnavailable
     */
    public function id(): int
    {
        return $this->branch()->id;
    }
}
