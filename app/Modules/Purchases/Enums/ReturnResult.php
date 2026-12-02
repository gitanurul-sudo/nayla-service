<?php

namespace App\Modules\Purchases\Enums;

/** Hasil retur dari supplier (§16.9; keputusan 7-2a, boleh dipecah per jumlah). */
enum ReturnResult: string
{
    case Tukar = 'tukar';
    case PotongNota = 'potong_nota';
    case UangKembali = 'uang_kembali';
    case Ditolak = 'ditolak';

    public function label(): string
    {
        return match ($this) {
            self::Tukar => 'Tukar barang',
            self::PotongNota => 'Potong nota',
            self::UangKembali => 'Uang kembali',
            self::Ditolak => 'Ditolak',
        };
    }

    /** Potong nota / uang kembali mencatat nominal. */
    public function hasAmount(): bool
    {
        return in_array($this, [self::PotongNota, self::UangKembali], true);
    }
}
