<?php

namespace App\Modules\Warranties\Enums;

/** Keputusan Admin atas klaim garansi (§14.3.5, §16.11; keputusan 7-5a). */
enum ClaimDecision: string
{
    case Menunggu = 'menunggu';
    case Valid = 'valid';
    case TidakValid = 'tidak_valid';

    public function label(): string
    {
        return match ($this) {
            self::Menunggu => 'Menunggu keputusan Admin',
            self::Valid => 'Valid — gratis',
            self::TidakValid => 'Tidak valid',
        };
    }
}
