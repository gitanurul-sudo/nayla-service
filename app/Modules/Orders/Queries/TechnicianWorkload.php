<?php

namespace App\Modules\Orders\Queries;

use App\Modules\Orders\Enums\Priority;
use App\Modules\Orders\Enums\ServiceMode;
use App\Modules\Orders\Enums\ServiceStatus;
use App\Modules\Orders\Models\Order;
use App\Modules\Orders\Models\OrderAssignment;
use App\Modules\Orders\Services\AssignmentService;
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
     * Antrean: penugasan aktif akun ini (AC-15). Yang bisa dikerjakan dulu (Menunggu Persetujuan
     * di bawah, CR-UJI-17), lalu Tinggi, pelanggan ditunggu, dan terlama dibuat.
     *
     * @return Collection<int, Order>
     */
    public function queue(User $technician, ?int $limit = null): Collection
    {
        return $this->activeOrders($technician)
            ->orderByRaw('CASE WHEN service_status = ? THEN 1 ELSE 0 END', [ServiceStatus::MenungguPersetujuan->value])
            // 'tinggi' > 'normal' secara leksikal: desc = Tinggi dulu (diuji di AC-15).
            ->orderByDesc('priority')
            ->orderByRaw('CASE WHEN service_mode = ? THEN 0 ELSE 1 END', [ServiceMode::Ditunggu->value])
            ->oldest('created_at')
            ->oldest('id')
            ->with('activeAssignment:id,order_id,started_at')
            ->when($limit !== null, fn (Builder $query) => $query->limit($limit))
            ->get(['id', 'order_number', 'device_brand', 'device_model', 'complaint', 'priority', 'service_status', 'service_mode', 'created_at']);
    }

    /**
     * Sudah diperbaiki akun ini, belum diambil pelanggan (CR-UJI-20): status Siap Diambil dan
     * penugasan akun ini berakhir karena perbaikan selesai. Terlama dulu.
     *
     * @return Collection<int, Order>
     */
    public function readyForPickup(User $technician): Collection
    {
        return Order::query()
            ->where('service_status', ServiceStatus::SiapDiambil)
            ->whereHas('assignments', fn (Builder $query) => $query
                ->where('technician_id', $technician->getKey())
                ->where('end_reason', AssignmentService::END_REPAIR_DONE))
            ->oldest('created_at')
            ->oldest('id')
            ->get(['id', 'order_number', 'device_brand', 'device_model', 'complaint', 'priority', 'service_status', 'service_mode', 'created_at']);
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
    /** @param  array{0: \Carbon\CarbonImmutable, 1: \Carbon\CarbonImmutable}|null  $range  rentang UTC berakhirnya penugasan */
    public function history(User $technician, ?array $range = null): LengthAwarePaginator
    {
        return $this->endedAssignments($technician)
            ->when($range, fn (Builder $query) => $query->where('ended_at', '>=', $range[0])->where('ended_at', '<', $range[1]))
            ->with('order:id,order_number,device_brand,device_model,service_status')
            ->latest('ended_at')
            ->latest('id')
            ->paginate(self::HISTORY_PER_PAGE, ['id', 'order_id', 'started_at', 'ended_at', 'end_reason'])
            ->withQueryString();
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
