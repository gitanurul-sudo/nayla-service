<?php

namespace App\Modules\Inventory\Branches;

use App\Modules\Inventory\Queries\TransferBoard;
use App\Modules\Orders\Enums\ServiceStatus;
use App\Modules\Orders\Models\Order;
use App\Modules\Users\Enums\Role;
use App\Modules\Users\Models\User;
use App\Support\Branches\Branch;
use App\Support\Branches\Contracts\BranchLifecycleCheck;
use App\Support\Branches\OwnerBranchContext;
use App\Support\Branches\SystemBranchContext;

/**
 * Syarat aktivasi / nonaktif cabang (Slice 9B, keputusan 4a). Ditaruh di Inventory karena modul ini
 * boleh membaca Users (Admin), Orders (pesanan berjalan), dan transfer stok miliknya sendiri.
 *
 * - Aktifkan: minimal satu Admin aktif ber-cabang ini.
 * - Nonaktifkan: tidak ada pesanan yang belum Selesai/Dibatalkan, dan tidak ada transfer stok
 *   dalam perjalanan dari/ke cabang ini (staf cabang nonaktif tidak bisa masuk untuk menuntaskannya).
 */
final class BranchReadiness implements BranchLifecycleCheck
{
    public function __construct(
        private readonly SystemBranchContext $system,
        private readonly TransferBoard $transfers,
        private readonly OwnerBranchContext $owner,
    ) {}

    public function blockActivation(Branch $branch): array
    {
        $hasAdmin = User::query()->where('branch_id', $branch->id)->where('role', Role::Admin)->where('is_active', true)->exists();

        return $hasAdmin ? [] : ["Belum ada akun Admin aktif untuk {$branch->code}."];
    }

    public function blockDeactivation(Branch $branch): array
    {
        $reasons = [];

        // Pesanan ber-cabang dibaca lewat konteks cabang itu (CLI: sistem; web: Owner), bukan bypass scope.
        $count = fn () => Order::query()
            ->whereNotIn('service_status', [ServiceStatus::Selesai->value, ServiceStatus::Dibatalkan->value])->count();
        $running = auth()->guard('web')->check()
            ? $this->owner->run($branch, $count)
            : $this->system->run($branch, $count);
        if ($running > 0) {
            $reasons[] = "Masih ada {$running} pesanan berjalan. Selesaikan atau batalkan dulu.";
        }

        $inTransit = $this->transfers->inTransitInvolving((int) $branch->id);
        if ($inTransit > 0) {
            $reasons[] = "Masih ada {$inTransit} transfer stok dalam perjalanan dari/ke cabang ini. Terima atau batalkan dulu.";
        }

        return $reasons;
    }
}
