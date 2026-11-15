<?php

namespace App\Support\Branches;

use App\Support\Branches\Exceptions\PublicBranchUnavailable;

/**
 * Konteks cabang untuk proses publik Customer — form konsultasi dan tracking
 * (ADR-001 §7.3 B).
 *
 * - Memakai satu-satunya cabang aktif.
 * - 0 atau lebih dari 1 cabang aktif → gagal tertutup.
 * - branch_id/kode cabang dari input Customer tidak pernah dibaca: kelas ini
 *   sengaja tidak menerima Request.
 * - Saat multi-cabang, cara memilih cabang publik ditentukan OD-04.
 */
final class PublicBranchContext
{
    /**
     * @throws PublicBranchUnavailable
     */
    public function branch(): Branch
    {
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
