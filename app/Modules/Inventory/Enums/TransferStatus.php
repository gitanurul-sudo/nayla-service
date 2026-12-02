<?php

namespace App\Modules\Inventory\Enums;

/** Status transfer stok antar cabang (Slice 9A; OD-06 mekanisme kirim → terima). */
enum TransferStatus: string
{
    case DalamPerjalanan = 'dalam_perjalanan';
    case Diterima = 'diterima';
    case Dibatalkan = 'dibatalkan';

    public function label(): string
    {
        return match ($this) {
            self::DalamPerjalanan => 'Dalam perjalanan',
            self::Diterima => 'Diterima',
            self::Dibatalkan => 'Dibatalkan',
        };
    }
}
