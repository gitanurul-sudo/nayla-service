<?php

namespace App\Modules\Payments\Enums;

/** Status bayar turunan, tidak disimpan (§9.2): dihitung dari ledger + total tagihan. */
enum PaymentStatus: string
{
    case Belum = 'belum';
    case Dp = 'dp';
    case Sebagian = 'sebagian';
    case Lunas = 'lunas';

    public function label(): string
    {
        return match ($this) {
            self::Belum => 'Belum Bayar',
            self::Dp => 'DP',
            self::Sebagian => 'DP / Sebagian',
            self::Lunas => 'Lunas',
        };
    }

    /** Nada warna pill di UI staf (kelas CSS pill-{tone}). */
    public function tone(): string
    {
        return match ($this) {
            self::Belum => 'neutral',
            self::Dp, self::Sebagian => 'warning',
            self::Lunas => 'success',
        };
    }
}
