<?php

namespace App\Modules\Reports\Queries;

use App\Modules\Customers\Contracts\CustomerInsights;
use App\Modules\Customers\Models\Customer;
use App\Modules\Orders\Enums\ServiceStatus;
use App\Modules\Orders\Models\Order;
use App\Modules\Payments\Queries\Billing;
use Illuminate\Database\Eloquent\Builder;

/**
 * Implementasi CustomerInsights (FR-ADM-CUS-02..07).
 *
 * - Total Pelanggan = profil unik (global, lintas cabang; konsultasi tidak membuat profil).
 * - Aktif = punya ≥1 pesanan belum tuntas (bukan Selesai/Dibatalkan) di cabang login.
 * - Repeat = ≥2 pesanan Selesai di cabang login; batal tidak dihitung.
 * - Tidak Aktif = sisanya (Total − Aktif).
 * Pesanan lewat model Order → scope cabang staf berlaku. Tanpa cache: berubah tiap status.
 */
final class CustomerInsightsQuery implements CustomerInsights
{
    public function __construct(private readonly Billing $billing) {}

    public function stats(): array
    {
        $total = Customer::query()->count();
        $active = Customer::query()->whereIn('id', $this->activeIds())->count();

        return [
            'total' => $total,
            'active' => $active,
            'repeat' => Customer::query()->whereIn('id', $this->repeatIds())->count(),
            'inactive' => max(0, $total - $active),
        ];
    }

    public function applySegment(Builder $query, string $segment): void
    {
        match ($segment) {
            'aktif' => $query->whereIn('id', $this->activeIds()),
            'repeat' => $query->whereIn('id', $this->repeatIds()),
            'tidak_aktif' => $query->whereNotIn('id', $this->activeIds()),
            default => null,
        };
    }

    public function summaries(array $customerIds): array
    {
        if ($customerIds === []) {
            return [];
        }

        $orders = Order::query()->whereIn('customer_id', $customerIds)
            ->get(['id', 'customer_id', 'device_brand', 'device_model', 'service_status', 'cancellation_fee']);
        $billing = $this->billing->summaries($orders);
        $latest = $orders->sortByDesc('id')->unique('customer_id')->keyBy('customer_id');

        $result = [];
        foreach ($customerIds as $id) {
            $last = $latest->get($id);
            $result[$id] = [
                'device' => $last ? trim($last->device_brand.' '.$last->device_model) : null,
                'status' => $last?->service_status->label(),
                'status_tone' => $last?->service_status->tone(),
                'net_paid' => (int) $orders->where('customer_id', $id)->sum(fn (Order $o) => $billing[(int) $o->getKey()]['net'] ?? 0),
            ];
        }

        return $result;
    }

    /** @return Builder<Order> */
    private function activeIds(): Builder
    {
        return Order::query()->select('customer_id')
            ->whereNotIn('service_status', [ServiceStatus::Selesai, ServiceStatus::Dibatalkan]);
    }

    /** @return Builder<Order> */
    private function repeatIds(): Builder
    {
        return Order::query()->select('customer_id')
            ->where('service_status', ServiceStatus::Selesai)
            ->groupBy('customer_id')
            ->havingRaw('count(*) >= 2');
    }
}
