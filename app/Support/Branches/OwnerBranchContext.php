<?php

namespace App\Support\Branches;

use App\Support\Branches\Contracts\OverseesAllBranches;
use App\Support\Branches\Exceptions\StaffBranchUnavailable;
use Illuminate\Contracts\Auth\Factory as AuthFactory;

/**
 * Konteks BACA untuk Owner (Slice 10, keputusan 1a/3a). Owner tidak terikat cabang; halaman Owner
 * menjalankan query per cabang di dalam run(), sehingga scope cabang yang sudah ada (StaffBranchScope)
 * tetap dipakai — tanpa bypass.
 *
 * - Hanya untuk akun yang login dan OverseesAllBranches (role Owner); selain itu ditolak.
 * - Selama run() aktif, TrustedBranchResolver: baca = cabang ini; TULIS data ber-cabang = ditolak
 *   (Owner hanya mengawasi, tidak mengerjakan pesanan/stok/pembayaran).
 * - Cabang nonaktif boleh dilihat (riwayat tetap ada). Di-bind scoped (per request).
 */
final class OwnerBranchContext
{
    private ?int $branchId = null;

    public function __construct(private readonly AuthFactory $auth) {}

    /**
     * @template TResult
     *
     * @param  callable(Branch): TResult  $callback
     * @return TResult
     *
     * @throws StaffBranchUnavailable
     */
    public function run(Branch $branch, callable $callback): mixed
    {
        $user = $this->auth->guard('web')->user();
        if (! $user instanceof OverseesAllBranches || ! $user->overseesAllBranches()) {
            throw new StaffBranchUnavailable(StaffBranchUnavailable::NOT_STAFF_ACCOUNT);
        }

        $trusted = Branch::query()->findOrFail($branch->getKey());
        $previous = $this->branchId;
        $this->branchId = (int) $trusted->id;

        try {
            return $callback($trusted);
        } finally {
            $this->branchId = $previous;
        }
    }

    public function isActive(): bool
    {
        return $this->branchId !== null;
    }

    public function id(): int
    {
        return $this->branchId ?? throw new StaffBranchUnavailable(StaffBranchUnavailable::MISSING_BRANCH);
    }
}
