<?php

namespace App\Modules\Reports\Queries;

use App\Modules\Orders\Enums\ServiceStatus;
use App\Modules\Orders\Models\Order;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

/**
 * Pesanan macet (Slice 12B, keputusan 2a 3a), cabang dari konteks (staf atau OwnerBranchContext):
 * - status belum final (selain Siap Diambil) dan tidak berubah > 7 hari, atau
 * - "Siap Diambil" > 30 hari belum diambil.
 *
 * "Update" = perubahan status terakhir (riwayat status); pesanan tanpa riwayat memakai waktu dibuat.
 */
final class StuckOrders
{
    public const IDLE_DAYS = 7;

    public const UNCLAIMED_DAYS = 30;

    /** Waktu perubahan status terakhir (UTC). Tanpa binding: aman dipakai di select dan where. */
    private const LAST_CHANGE = 'coalesce((select max(h.created_at) from order_status_histories h where h.order_id = orders.id), orders.created_at)';

    /** @return Collection<int, Order> terlama dulu; atribut tambahan: last_change_at, stuck_days, stuck_reason */
    public function list(?int $limit = null): Collection
    {
        $now = CarbonImmutable::now('UTC');

        return $this->query()
            ->select(['orders.id', 'orders.branch_id', 'orders.order_number', 'orders.customer_id', 'orders.device_brand', 'orders.device_model', 'orders.service_status', 'orders.created_at'])
            ->selectRaw(self::LAST_CHANGE.' as last_change_at')
            ->with('customer:id,name')
            ->orderBy('last_change_at')
            ->orderBy('orders.id')
            ->when($limit, fn (Builder $q) => $q->limit($limit))
            ->get()
            ->each(function (Order $order) use ($now) {
                $since = CarbonImmutable::parse((string) $order->getAttribute('last_change_at'), 'UTC');
                $order->setAttribute('last_change_at', $since);
                $order->setAttribute('stuck_days', (int) $since->diffInDays($now));
                $order->setAttribute('stuck_reason', $order->service_status === ServiceStatus::SiapDiambil ? 'belum_diambil' : 'tanpa_update');
            });
    }

    public function count(): int
    {
        return $this->query()->count();
    }

    /** @return Builder<Order> */
    private function query(): Builder
    {
        $now = CarbonImmutable::now('UTC');
        $active = array_values(array_map(fn (ServiceStatus $s) => $s->value, array_filter(
            ServiceStatus::cases(),
            fn (ServiceStatus $s) => ! $s->isTerminal() && $s !== ServiceStatus::SiapDiambil,
        )));

        return Order::query()->where(function (Builder $q) use ($active, $now) {
            $q->where(fn (Builder $idle) => $idle->whereIn('orders.service_status', $active)
                ->whereRaw(self::LAST_CHANGE.' < ?', [$now->subDays(self::IDLE_DAYS)]))
                ->orWhere(fn (Builder $ready) => $ready->where('orders.service_status', ServiceStatus::SiapDiambil->value)
                    ->whereRaw(self::LAST_CHANGE.' < ?', [$now->subDays(self::UNCLAIMED_DAYS)]));
        });
    }
}
