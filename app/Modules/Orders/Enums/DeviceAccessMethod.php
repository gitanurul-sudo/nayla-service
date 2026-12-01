<?php

namespace App\Modules\Orders\Enums;

/**
 * Metode akses perangkat (G1a FINAL, SRS §14.2.1, §16.12). Field non-rahasia.
 * Hanya pin/password/pola yang punya nilai rahasia terenkripsi (G1, TS-2-B).
 */
enum DeviceAccessMethod: string
{
    case TidakPerlu = 'tidak_perlu';
    case DibukaPelanggan = 'dibuka_pelanggan';
    case TidakBersedia = 'tidak_bersedia';
    case Pin = 'pin';
    case Password = 'password';
    case Pola = 'pola';

    public function label(): string
    {
        return match ($this) {
            self::TidakPerlu => 'Tidak memerlukan akses',
            self::DibukaPelanggan => 'Dibuka pelanggan sendiri',
            self::TidakBersedia => 'Pelanggan tidak bersedia',
            self::Pin => 'PIN',
            self::Password => 'Password',
            self::Pola => 'Pola',
        };
    }

    public function requiresSecret(): bool
    {
        return in_array($this, [self::Pin, self::Password, self::Pola], true);
    }
}
