<?php

namespace App\Modules\Orders\Events;

use App\Modules\Orders\Models\Order;
use App\Modules\Users\Models\User;

/**
 * Pesanan baru tersimpan, dikirim DI DALAM transaksi penerimaan: listener yang gagal (mis. klaim
 * garansi tidak sah) membatalkan seluruh penerimaan. $warrantyClaim = data klaim dari form
 * (diteruskan apa adanya; divalidasi modul Warranties).
 */
final class OrderReceived
{
    /** @param array<string, mixed> $warrantyClaim */
    public function __construct(
        public readonly Order $order,
        public readonly User $admin,
        public readonly array $warrantyClaim = [],
    ) {}
}
