<?php

namespace App\Modules\Diagnosis\Enums;

/** Status satu versi penawaran (Slice 3B). Hanya satu versi "terkirim" per pesanan. */
enum QuoteStatus: string
{
    case Terkirim = 'terkirim';
    case Diganti = 'diganti';
    case Disetujui = 'disetujui';
    case Ditolak = 'ditolak';

    public function label(): string
    {
        return match ($this) {
            self::Terkirim => 'Menunggu jawaban pelanggan',
            self::Diganti => 'Diganti versi baru',
            self::Disetujui => 'Disetujui pelanggan',
            self::Ditolak => 'Ditolak pelanggan',
        };
    }
}
