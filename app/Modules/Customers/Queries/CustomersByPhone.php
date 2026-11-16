<?php

namespace App\Modules\Customers\Queries;

use App\Modules\Customers\Models\Customer;
use Illuminate\Database\Eloquent\Collection;

/**
 * Profil pelanggan yang memakai nomor WhatsApp kanonik yang sama (keputusan N2, H3, H3a).
 *
 * Kecocokan selalu PERSIS pada bentuk +62 (bukan pencarian sebagian). Satu nomor boleh
 * dipakai beberapa profil; kelas ini hanya menemukan profil tersebut agar Admin dapat
 * memilih atau mengonfirmasi. Tidak ada penggabungan otomatis.
 */
final class CustomersByPhone
{
    /**
     * @return Collection<int, Customer>
     */
    public function find(string $canonicalPhone, ?int $exceptCustomerId = null): Collection
    {
        return Customer::query()
            ->where('phone', $canonicalPhone)
            ->when($exceptCustomerId !== null, fn ($query) => $query->whereKeyNot($exceptCustomerId))
            ->orderBy('id')
            ->get(['id', 'name', 'phone']);
    }

    public function isUsedByAnotherCustomer(string $canonicalPhone, ?int $exceptCustomerId = null): bool
    {
        return Customer::query()
            ->where('phone', $canonicalPhone)
            ->when($exceptCustomerId !== null, fn ($query) => $query->whereKeyNot($exceptCustomerId))
            ->exists();
    }
}
