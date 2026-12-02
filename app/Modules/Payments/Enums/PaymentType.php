<?php

namespace App\Modules\Payments\Enums;

/** Jenis transaksi kas pesanan. Refund = transaksi terpisah, tidak mengubah pembayaran (DEC-24). */
enum PaymentType: string
{
    case Pembayaran = 'pembayaran';
    case Refund = 'refund';

    public function label(): string
    {
        return $this === self::Pembayaran ? 'Pembayaran' : 'Refund';
    }
}
