<?php

namespace App\Modules\Orders\Policies;

use App\Modules\Orders\Models\Order;
use App\Modules\Users\Enums\Role;
use App\Modules\Users\Models\User;

/**
 * Otorisasi aksi pesanan (spec §5; T3). Lapis kedua setelah middleware role:admin
 * dan scope cabang. Teknisi tidak mengubah status/penugasan/prioritas (D11, D14, D13).
 * Akses Teknisi baca-saja lewat penugasan aktif menyusul di 3.2.7.
 */
class OrderPolicy
{
    public function manage(User $user, Order $order): bool
    {
        return $user->role === Role::Admin
            && $user->is_active
            && (int) $user->branch_id === (int) $order->branch_id;
    }
}
