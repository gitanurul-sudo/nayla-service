<?php

namespace App\Modules\Orders\Services;

use App\Modules\Orders\Enums\Priority;
use App\Modules\Orders\Models\Order;
use App\Modules\Users\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Ubah prioritas (D13, PRIO-1, PRIO-1a; AC-38). Hanya Admin.
 * Setiap perubahan → satu baris order_priority_changes dalam transaksi yang sama.
 * Pesanan selesai/dibatalkan → ditolak, histori tidak ditulis (PRIO-1a).
 */
class PriorityService
{
    public function change(Order $order, Priority $to, User $admin): Order
    {
        return DB::transaction(function () use ($order, $to, $admin) {
            $order = Order::query()->whereKey($order->getKey())->lockForUpdate()->firstOrFail();

            if ($order->service_status->isTerminal()) {
                throw ValidationException::withMessages([
                    'priority' => 'Prioritas tidak bisa diubah karena pesanan sudah '.mb_strtolower($order->service_status->label()).'.',
                ]);
            }

            $from = $order->priority;

            if ($from === $to) {
                throw ValidationException::withMessages(['priority' => "Prioritas sudah {$to->label()}."]);
            }

            $order->forceFill(['priority' => $to])->save();
            $order->priorityChanges()->create([
                'from_priority' => $from,
                'to_priority' => $to,
                'changed_by' => $admin->getKey(),
            ]);

            return $order;
        });
    }
}
