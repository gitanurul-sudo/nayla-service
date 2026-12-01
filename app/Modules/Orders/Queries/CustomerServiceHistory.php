<?php

namespace App\Modules\Orders\Queries;

use App\Modules\Orders\Models\Order;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;

/**
 * Riwayat servis satu profil, HANYA cabang login (H1, H2, AR-1).
 * Form penerimaan: 10 terbaru. Halaman "Lihat Semua": berpaginasi.
 */
final class CustomerServiceHistory
{
    public const LATEST_LIMIT = 10;

    public const PER_PAGE = 20;

    /**
     * @return Collection<int, Order>
     */
    public function latest(int $customerId): Collection
    {
        return $this->query($customerId)->limit(self::LATEST_LIMIT)->get();
    }

    /**
     * @return LengthAwarePaginator<int, Order>
     */
    public function paginate(int $customerId): LengthAwarePaginator
    {
        return $this->query($customerId)->paginate(self::PER_PAGE);
    }

    /**
     * @return Builder<Order>
     */
    private function query(int $customerId): Builder
    {
        return Order::query()
            ->where('customer_id', $customerId)
            ->with('serviceCategory:id,name')
            ->latest('created_at')
            ->latest('id')
            ->select(['id', 'order_number', 'customer_id', 'service_category_id', 'device_brand', 'device_model', 'initial_need', 'service_status', 'created_at']);
    }
}
