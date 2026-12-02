<?php

namespace App\Modules\Orders\Events;

use App\Modules\Orders\Models\DeviceHandover;
use App\Modules\Orders\Models\Order;

/**
 * HP diserahkan ke pelanggan (kind "diambil"), dikirim DI DALAM transaksi serah terima: listener
 * yang gagal membatalkan seluruh serah terima. $warrantyChoices = pilihan masa garansi dari form
 * (diteruskan apa adanya; divalidasi modul Warranties).
 */
final class DeviceHandedOver
{
    /** @param array<string, mixed> $warrantyChoices */
    public function __construct(
        public readonly Order $order,
        public readonly DeviceHandover $handover,
        public readonly array $warrantyChoices = [],
    ) {}
}
