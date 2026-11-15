<?php

namespace App\Support\Branches;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Scope;

/**
 * Global scope isolasi cabang (ADR-001 §4.2, §7.4 butir 2): setiap query model
 * bisnis dibatasi ke cabang dari TrustedBranchResolver — sesi staf, atau konteks
 * sistem untuk CLI/queue.
 *
 * Tanpa keduanya (guest) query GAGAL dengan StaffBranchUnavailable — tidak pernah
 * diam-diam mengembalikan data semua cabang. Proses publik wajib memakai
 * forPublicBranch() secara eksplisit.
 */
final class StaffBranchScope implements Scope
{
    public function apply(Builder $builder, Model $model): void
    {
        $builder->where($model->qualifyColumn('branch_id'), app(TrustedBranchResolver::class)->forRead());
    }
}
