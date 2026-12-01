<?php

namespace App\Modules\Orders\Enums;

/** Mode layanan opsional (N4, §16.4) — bukan status, bukan prioritas. */
enum ServiceMode: string
{
    case Ditunggu = 'ditunggu';
    case Ditinggal = 'ditinggal';

    public function label(): string
    {
        return match ($this) {
            self::Ditunggu => 'Ditunggu',
            self::Ditinggal => 'Ditinggal',
        };
    }
}
