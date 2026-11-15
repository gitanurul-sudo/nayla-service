<?php

namespace App\Support\Branches;

use App\Support\Branches\Contracts\HasStaffBranch;
use App\Support\Branches\Exceptions\StaffBranchUnavailable;
use Illuminate\Contracts\Auth\Factory as AuthFactory;

/**
 * Konteks cabang untuk Admin/Teknisi yang sudah login (ADR-001 §7.3 A).
 *
 * - Satu-satunya sumber cabang: users.branch_id akun yang terautentikasi.
 * - branch_id kosong, cabang tidak ditemukan, atau cabang nonaktif → ditolak.
 * - TIDAK ada fallback ke "satu-satunya cabang aktif" atau ke NS01.
 * - Input request (form, query string, header, cookie) tidak pernah dibaca.
 *
 * Konteks publik Customer ada di PublicBranchContext; keduanya sengaja
 * tidak digabung.
 */
final class StaffBranchContext
{
    public function __construct(private readonly AuthFactory $auth) {}

    /**
     * Cabang aktif akun yang login.
     *
     * @throws StaffBranchUnavailable
     */
    public function branch(): Branch
    {
        $user = $this->auth->guard('web')->user();

        if ($user === null) {
            throw new StaffBranchUnavailable(StaffBranchUnavailable::NOT_AUTHENTICATED);
        }

        if (! $user instanceof HasStaffBranch) {
            throw new StaffBranchUnavailable(StaffBranchUnavailable::NOT_STAFF_ACCOUNT);
        }

        $branchId = $user->staffBranchId();

        if ($branchId === null) {
            throw new StaffBranchUnavailable(StaffBranchUnavailable::MISSING_BRANCH);
        }

        $branch = Branch::query()->find($branchId);

        if ($branch === null) {
            throw new StaffBranchUnavailable(StaffBranchUnavailable::BRANCH_NOT_FOUND);
        }

        if (! $branch->is_active) {
            throw new StaffBranchUnavailable(StaffBranchUnavailable::BRANCH_INACTIVE);
        }

        return $branch;
    }

    /**
     * @throws StaffBranchUnavailable
     */
    public function id(): int
    {
        return $this->branch()->id;
    }
}
