<?php

namespace App\Modules\Orders\Queries;

use App\Modules\Orders\Enums\Priority;
use App\Modules\Orders\Models\Order;
use App\Modules\Orders\Models\OrderAssignment;
use App\Modules\Users\Models\User;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;

/**
 * Data kerja akun Teknisi (3.2.7; D5, D8, D13, AR-4; AC-15, AC-17, AC-55).
 *
 * - Milik AKUN Teknisi (akun bersama, D8), bukan orang tertentu.
 * - Pesanan selalu lewat model Order → global scope cabang staf tetap berlaku.
 * - Sengaja tanpa cache: antrean berubah tiap penugasan/status dan per akun;
 *   cache justru berisiko menampilkan pesanan yang sudah dialihkan. Query memakai
 *   index active_order_id/technician_id dan (branch_id, priority, created_at).
 */
final class TechnicianWorkload
{
    public const HISTORY_PER_PAGE = 20;

    public const DASHBOARD_PREVIEW = 5;

    /**
     * Antrean: penugasan aktif akun ini, Tinggi dulu lalu terlama dibuat (AC-15).
     *
     * @return Collection<int, Order>
     */
    public function queue(User $technician, ?int $limit = null): Collection
    {
        return $this->activeOrders($technician)
            // 'tinggi' > 'normal' secara leksikal: desc = Tinggi dulu (diuji di AC-15).
            ->orderByDesc('priority')
            ->oldest('created_at')
            ->oldest('id')
            ->with('activeAssignment:id,order_id,started_at')
            ->when($limit !== null, fn (Builder $query) => $query->limit($limit))
            ->get(['id', 'order_number', 'device_brand', 'device_model', 'complaint', 'priority', 'service_status', 'created_at']);
    }

    /**
     * Kartu dashboard yang bisa dihitung ulang dari DB (FR-TEK-DSH-12, FR-TEK-ANT-08).
     *
     * @return array{active: int, high: int, finished: int}
     */
    public function counts(User $technician): array
    {
        return [
            'active' => $this->activeCount($technician),
            'high' => $this->activeOrders($technician)->where('priority', Priority::Tinggi)->count(),
            'finished' => $this->endedAssignments($technician)->count(),
        ];
    }

    public function activeCount(User $technician): int
    {
        return $this->activeOrders($technician)->count();
    }

    /**
     * Riwayat penugasan yang sudah berakhir, baca-saja (D5, G1b). Hanya kolom minimum.
     *
     * @return LengthAwarePaginator<int, OrderAssignment>
     */
    public function history(User $technician): LengthAwarePaginator
    {
        return $this->endedAssignments($technician)
            ->with('order:id,order_number,device_brand,device_model,service_status')
            ->latest('ended_at')
            ->latest('id')
            ->paginate(self::HISTORY_PER_PAGE, ['id', 'order_id', 'started_at', 'ended_at', 'end_reason']);
    }

    /**
     * @return Builder<Order>
     */
    private function activeOrders(User $technician): Builder
    {
        return Order::query()->whereHas('activeAssignment', fn (Builder $query) => $query->where('technician_id', $technician->getKey()));
    }

    /**
     * whereHas('order') memastikan scope cabang Order ikut menyaring riwayat.
     *
     * @return Builder<OrderAssignment>
     */
    private function endedAssignments(User $technician): Builder
    {
        return OrderAssignment::query()
            ->where('technician_id', $technician->getKey())
            ->whereNotNull('ended_at')
            ->whereHas('order');
    }
}
