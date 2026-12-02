<?php

namespace App\Support\Branches;

use App\Support\Branches\Exceptions\ProvisioningBranchUnavailable;

/**
 * Konteks sistem/CLI untuk provisioning akun staf (ADR-001 §7.3 C).
 *
 * - Dengan kode eksplisit: kode harus ditemukan (persis). Cabang NONAKTIF diizinkan (Slice 9B):
 *   akun disiapkan sebelum `nayla:branch-activate` (yang mewajibkan Admin aktif); staf cabang
 *   nonaktif tetap ditolak saat login (StaffBranchContext) sampai cabang diaktifkan.
 * - Tanpa kode: satu-satunya cabang aktif; 0 atau lebih dari 1 → gagal tertutup.
 * - Dipanggil sebelum akun dibuat, sehingga kegagalan berarti tidak ada akun.
 *
 * Sengaja terpisah dari StaffBranchContext dan PublicBranchContext.
 */
final class ProvisioningBranchResolver
{
    /**
     * @throws ProvisioningBranchUnavailable
     */
    public function resolve(?string $code): Branch
    {
        return $code === null ? $this->onlyActiveBranch() : $this->byCode($code);
    }

    private function byCode(string $code): Branch
    {
        $branch = Branch::query()->where('code', $code)->first();

        // Perbandingan ketat di PHP: collation MySQL tidak peka huruf besar/kecil.
        if ($branch === null || $branch->code !== $code) {
            throw new ProvisioningBranchUnavailable("Cabang dengan kode \"{$code}\" tidak ditemukan. Akun tidak dibuat.");
        }

        return $branch;
    }

    private function onlyActiveBranch(): Branch
    {
        $active = Branch::query()->active()->orderBy('id')->limit(2)->get();

        if ($active->count() !== 1) {
            throw new ProvisioningBranchUnavailable(sprintf(
                'Cabang tidak dapat ditentukan otomatis: jumlah cabang aktif %s (harus tepat 1). '
                .'Gunakan --branch=KODE. Akun tidak dibuat.',
                $active->count() === 0 ? '0' : 'lebih dari 1',
            ));
        }

        return $active->first();
    }
}
