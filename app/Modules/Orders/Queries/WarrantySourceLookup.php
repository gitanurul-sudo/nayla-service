<?php

namespace App\Modules\Orders\Queries;

use App\Modules\Orders\Enums\ServiceStatus;
use App\Modules\Orders\Models\Order;
use App\Support\Branches\StaffBranchScope;
use Illuminate\Database\Eloquent\Builder;

/**
 * Nota asal klaim garansi lintas cabang (Slice 9B; OD-09 keputusan 3a). Pengecualian isolasi terdaftar.
 *
 * Admin cabang B boleh membuat klaim dari nota cabang A. Pencarian sengaja sempit:
 * - nota wajib milik pelanggan yang SAMA (customer_id profil terpilih), Selesai, dan bukan nota klaim;
 * - hanya kolom ringkas (nomor, cabang, perangkat) — tanpa PIN, biaya, catatan, atau riwayat;
 * - baca saja; penulisan tetap dibatasi BranchScopedBuilder ke branch_id cabang staf.
 */
final class WarrantySourceLookup
{
    private const COLUMNS = ['id', 'branch_id', 'order_number', 'customer_id', 'device_brand', 'device_model', 'service_status', 'warranty_of_order_id'];

    public function byId(int $orderId, int $customerId): ?Order
    {
        return $this->eligible($customerId)->whereKey($orderId)->first(self::COLUMNS);
    }

    public function byNumber(string $orderNumber, int $customerId): ?Order
    {
        return $this->eligible($customerId)->where('order_number', mb_strtoupper(trim($orderNumber)))->first(self::COLUMNS);
    }

    /** Nomor & cabang nota (untuk tampilan tautan nota asal / nota klaim lintas cabang). */
    public function summary(int $orderId): ?Order
    {
        return $this->unscoped()->whereKey($orderId)->with('branch:id,code')->first(['id', 'branch_id', 'order_number']);
    }

    /** @return Builder<Order> */
    private function eligible(int $customerId): Builder
    {
        return $this->unscoped()->where('customer_id', $customerId)
            ->where('service_status', ServiceStatus::Selesai)->whereNull('warranty_of_order_id')->with('branch:id,code,name');
    }

    /** @return Builder<Order> */
    private function unscoped(): Builder
    {
        return Order::query()->withoutGlobalScope(StaffBranchScope::class);
    }
}
