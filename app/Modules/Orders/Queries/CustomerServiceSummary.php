<?php

namespace App\Modules\Orders\Queries;

use App\Modules\Orders\Enums\ServiceStatus;
use App\Modules\Orders\Models\Order;
use Illuminate\Support\Carbon;

/**
 * Ringkasan pesanan per profil, HANYA cabang login (RP-1, RP-2, H1; spec §2.5).
 *
 * Satu query agregat untuk banyak kandidat (tanpa N+1). Cabang dibatasi global
 * scope Order (BelongsToBranch), tanpa withoutGlobalScope.
 */
final class CustomerServiceSummary
{
    /**
     * @param  list<int>  $customerIds
     * @return array<int, array{total: int, running: int, done: int, cancelled: int, last_at: ?Carbon}>
     */
    public function forCustomers(array $customerIds): array
    {
        $empty = ['total' => 0, 'running' => 0, 'done' => 0, 'cancelled' => 0, 'last_at' => null];
        $summaries = array_fill_keys($customerIds, $empty);

        if ($customerIds === []) {
            return $summaries;
        }

        $done = ServiceStatus::Selesai->value;
        $cancelled = ServiceStatus::Dibatalkan->value;

        $rows = Order::query()
            ->whereIn('customer_id', $customerIds)
            ->groupBy('customer_id')
            ->selectRaw(
                'customer_id, COUNT(*) AS total, '
                .'SUM(service_status NOT IN (?, ?)) AS running, '
                .'SUM(service_status = ?) AS done, '
                .'SUM(service_status = ?) AS cancelled, '
                .'MAX(created_at) AS last_at',
                [$done, $cancelled, $done, $cancelled],
            )
            ->get();

        foreach ($rows as $row) {
            $summaries[(int) $row->customer_id] = [
                'total' => (int) $row->total,
                'running' => (int) $row->running,
                'done' => (int) $row->done,
                'cancelled' => (int) $row->cancelled,
                'last_at' => $row->last_at ? Carbon::parse($row->last_at, 'UTC') : null,
            ];
        }

        return $summaries;
    }
}
