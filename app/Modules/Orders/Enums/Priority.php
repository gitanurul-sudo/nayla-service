<?php

namespace App\Modules\Orders\Enums;

/** Prioritas pesanan (D13/PRIO-1). Disimpan di orders, hanya Admin yang mengubah. */
enum Priority: string
{
    case Normal = 'normal';
    case Tinggi = 'tinggi';

    public function label(): string
    {
        return match ($this) {
            self::Normal => 'Normal',
            self::Tinggi => 'Tinggi',
        };
    }
}
