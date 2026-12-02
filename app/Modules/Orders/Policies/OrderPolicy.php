<?php

namespace App\Modules\Orders\Policies;

use App\Modules\Orders\Models\Order;
use App\Modules\Users\Enums\Role;
use App\Modules\Users\Models\User;
use Illuminate\Auth\Access\Response;

/**
 * Otorisasi aksi pesanan (spec §5; T3). Lapis kedua setelah middleware role
 * dan scope cabang. Teknisi tidak mengubah status/penugasan/prioritas (D11, D14, D13).
 *
 * Akses akun Teknisi (3.2.7; D5, AR-4, G1, G1b; AC-16, AC-17, AC-51):
 * - viewAsTechnician: pernah/sedang ditugaskan → detail baca-saja (G1b).
 * - viewSensitiveAsTechnician: HANYA penugasan aktif → foto, data pelanggan, nilai akses.
 * Selain itu 404 (denyAsNotFound), bukan 403, agar keberadaan pesanan tidak bocor (AT-04).
 */
class OrderPolicy
{
    public function manage(User $user, Order $order): bool
    {
        return $user->role === Role::Admin
            && $user->is_active
            && (int) $user->branch_id === (int) $order->branch_id;
    }

    public function viewAsTechnician(User $user, Order $order): Response
    {
        return $this->technicianOfBranch($user, $order)
            && $order->assignments()->where('technician_id', $user->getKey())->exists()
                ? Response::allow()
                : Response::denyAsNotFound();
    }

    public function viewSensitiveAsTechnician(User $user, Order $order): Response
    {
        return $this->technicianOfBranch($user, $order)
            && $order->activeAssignment()->where('technician_id', $user->getKey())->exists()
                ? Response::allow()
                : Response::denyAsNotFound();
    }

    private function technicianOfBranch(User $user, Order $order): bool
    {
        return $user->role === Role::Teknisi
            && $user->is_active
            && (int) $user->branch_id === (int) $order->branch_id;
    }
}
