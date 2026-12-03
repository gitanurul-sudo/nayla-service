<?php

namespace App\Support\Branches;

use App\Support\Audit\SecurityAudit;
use App\Support\Branches\Contracts\BranchLifecycleCheck;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Contracts\Container\Container;
use Illuminate\Support\Facades\DB;

/**
 * Aktivasi / nonaktif cabang — satu aturan untuk artisan (`nayla:branch-activate`) dan web Owner
 * (Slice 9B/10B, keputusan 4a).
 *
 * Aktifkan: alamat wajib + syarat modul (Admin aktif). Nonaktifkan: bukan NS01 + syarat modul
 * (tanpa pesanan berjalan / transfer dalam perjalanan). Dicatat di Audit Log.
 */
final class BranchActivation
{
    public const MAIN_BRANCH = 'NS01';

    public function __construct(
        private readonly Container $container,
        private readonly SecurityAudit $audit,
    ) {}

    /**
     * @return array{status: 'done'|'unchanged'|'blocked', reasons: list<string>}
     */
    public function set(Branch $branch, bool $active, ?Authenticatable $actor): array
    {
        return DB::transaction(function () use ($branch, $active, $actor) {
            $branch = Branch::query()->whereKey($branch->getKey())->lockForUpdate()->firstOrFail();
            if ($branch->is_active === $active) {
                return ['status' => 'unchanged', 'reasons' => []];
            }

            $reasons = $active ? $this->activationReasons($branch) : $this->deactivationReasons($branch);
            if ($reasons !== []) {
                return ['status' => 'blocked', 'reasons' => $reasons];
            }

            $branch->forceFill(['is_active' => $active])->save();
            $this->audit->record($active ? 'branch.activated' : 'branch.deactivated', 'branch', (int) $branch->id, (int) $branch->id, $actor);

            return ['status' => 'done', 'reasons' => []];
        });
    }

    /** @return list<string> */
    public function activationReasons(Branch $branch): array
    {
        $reasons = trim((string) $branch->address) === '' ? ['Alamat toko belum diisi.'] : [];
        foreach ($this->checks() as $check) {
            array_push($reasons, ...$check->blockActivation($branch));
        }

        return $reasons;
    }

    /** @return list<string> */
    public function deactivationReasons(Branch $branch): array
    {
        if ($branch->code === self::MAIN_BRANCH) {
            return ['NS01 adalah cabang utama dan tidak boleh dinonaktifkan.'];
        }

        $reasons = [];
        foreach ($this->checks() as $check) {
            array_push($reasons, ...$check->blockDeactivation($branch));
        }

        return $reasons;
    }

    /** @return iterable<BranchLifecycleCheck> */
    private function checks(): iterable
    {
        return $this->container->tagged(BranchLifecycleCheck::TAG);
    }
}
