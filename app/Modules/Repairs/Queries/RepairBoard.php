<?php

namespace App\Modules\Repairs\Queries;

use App\Modules\Diagnosis\Models\Diagnosis;
use App\Modules\Inventory\Models\SparePart;
use App\Modules\Orders\Enums\ServiceStatus;
use App\Modules\Orders\Models\Order;
use App\Modules\Repairs\Models\PartUsage;
use App\Modules\Repairs\Models\Repair;
use App\Modules\Repairs\Models\RepairLog;
use App\Modules\Users\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Query\Builder as QueryBuilder;

/**
 * Data baca perbaikan (Slice 5B). Pesanan selalu lewat model Order → scope cabang staf berlaku.
 * Sengaja tanpa cache: berubah tiap klik teknisi/Admin dan dipakai untuk keputusan kerja.
 */
final class RepairBoard
{
    /**
     * Pesanan Dalam Perbaikan yang sudah ditandai selesai pada putaran perbaikan saat ini.
     *
     * @return Builder<Order>
     */
    public function awaitingCheck(): Builder
    {
        return Order::query()
            ->where('service_status', ServiceStatus::DalamPerbaikan)
            ->whereExists(fn (QueryBuilder $query) => $query->from('repairs')
                ->whereColumn('repairs.order_id', 'orders.id')
                ->whereNotNull('repairs.technical_done_at')
                ->whereRaw("repairs.technical_done_at >= coalesce((select max(h.created_at) from order_status_histories h where h.order_id = orders.id and h.to_status = 'dalam_perbaikan'), repairs.technical_done_at)"));
    }

    /**
     * Laporan kerusakan tambahan yang belum ditindak dengan penawaran revisi (§16.6).
     *
     * @return Builder<Order>
     */
    public function extraDamagePending(): Builder
    {
        return Order::query()
            ->where('service_status', ServiceStatus::DalamPerbaikan)
            ->whereExists(fn (QueryBuilder $query) => $query->from('repair_logs')
                ->whereColumn('repair_logs.order_id', 'orders.id')
                ->where('repair_logs.type', RepairLog::KERUSAKAN_TAMBAHAN)
                ->whereRaw('repair_logs.created_at >= coalesce((select max(q.sent_at) from quotes q where q.order_id = orders.id), repair_logs.created_at)'));
    }

    /** @return list<int> */
    public function awaitingCheckIds(): array
    {
        return $this->awaitingCheck()->pluck('orders.id')->map(fn ($id) => (int) $id)->all();
    }

    /** Selesai Minggu Ini (FR-TEK-DSH-03): perbaikan teknis selesai, bukan pembayaran/penyerahan. */
    /** Perbaikan teknis selesai oleh akun ini dalam rentang UTC [start, end) (CR-UJI-18). */
    public function finishedBetween(User $technician, CarbonImmutable $start, CarbonImmutable $end): int
    {
        return Repair::query()
            ->where('technical_done_by', $technician->getKey())
            ->where('technical_done_at', '>=', $start)
            ->where('technical_done_at', '<', $end)
            ->whereHas('order')
            ->count();
    }

    public function latestExtraDamage(Order $order): ?RepairLog
    {
        return $this->extraDamagePending()->whereKey($order->getKey())->exists()
            ? RepairLog::query()->where('order_id', $order->getKey())->where('type', RepairLog::KERUSAKAN_TAMBAHAN)->latest('id')->first()
            : null;
    }

    /**
     * Data panel perbaikan di detail pesanan (teknisi & Admin).
     *
     * @return array<string, mixed>
     */
    public function panel(Order $order): array
    {
        $repair = Repair::query()->where('order_id', $order->getKey())->with('doneBy:id,name')->first();
        $awaiting = $order->service_status === ServiceStatus::DalamPerbaikan
            && $this->awaitingCheck()->whereKey($order->getKey())->exists();

        return [
            'repair' => $repair,
            'awaitingCheck' => $awaiting,
            'usages' => PartUsage::query()->where('order_id', $order->getKey())
                ->with(['sparePart:id,name,sku', 'creator:id,name', 'returns.creator:id,name'])
                ->orderBy('id')->get(),
            'repairLogs' => RepairLog::query()->where('order_id', $order->getKey())->with('creator:id,name')->orderBy('id')->get(),
            'extraDamage' => $order->service_status === ServiceStatus::DalamPerbaikan ? $this->latestExtraDamage($order) : null,
        ];
    }

    /**
     * Pilihan sparepart untuk form pemakaian: aktif, stok cabang ini; kebutuhan diagnosis di atas.
     *
     * @return Collection<int, SparePart>
     */
    public function partOptions(Order $order): Collection
    {
        $needed = Diagnosis::query()->where('order_id', $order->getKey())->first()
            ?->latestVersion()->with('partNeeds:id,diagnosis_version_id,spare_part_id')->first()
            ?->partNeeds->pluck('spare_part_id')->filter()->map(fn ($id) => (int) $id)->unique()->values()->all() ?? [];

        // Hanya barang yang ada stoknya di cabang ini + kebutuhan diagnosis (CR-UJI-17): bukan 2.000+ katalog.
        return SparePart::query()->active()
            ->with('branchBalance:id,spare_part_id,available')
            ->where(fn ($query) => $query
                ->whereHas('branchBalance', fn ($q) => $q->where('available', '>', 0))
                ->orWhereIn('spare_parts.id', $needed))
            ->orderBy('name')
            ->get(['id', 'name', 'sku'])
            ->sortByDesc(fn (SparePart $part) => in_array($part->id, $needed, true))
            ->values()
            ->each(fn (SparePart $part) => $part->setAttribute('is_needed', in_array($part->id, $needed, true)));
    }
}
