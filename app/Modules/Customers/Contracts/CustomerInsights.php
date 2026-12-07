<?php

namespace App\Modules\Customers\Contracts;

use App\Modules\Customers\Models\Customer;
use Illuminate\Database\Eloquent\Builder;

/**
 * Statistik & ringkasan pelanggan yang butuh data pesanan/pembayaran (FR-ADM-CUS-02..07).
 * Customers tidak boleh bergantung pada Orders (AR-2), jadi kontrak ada di sini dan
 * implementasinya disediakan modul Reports (dependency inversion).
 */
interface CustomerInsights
{
    public const SEGMENTS = ['aktif', 'repeat', 'tidak_aktif'];

    /** @return array{total: int, active: int, repeat: int, inactive: int} */
    public function stats(): array;

    /** @param  Builder<Customer>  $query */
    public function applySegment(Builder $query, string $segment): void;

    /**
     * @param  list<int>  $customerIds
     * @return array<int, array{device: ?string, status: ?string, status_tone: ?string, net_paid: int}>
     */
    public function summaries(array $customerIds): array;
}
