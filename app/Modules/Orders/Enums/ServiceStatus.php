<?php

namespace App\Modules\Orders\Enums;

/**
 * Status pesanan (SRS §7.1; spec 3.2 §2.2). Transisi hanya lewat
 * StatusTransitionService (3.2.6). Status diagnosis = dimensi terpisah (G11b).
 */
enum ServiceStatus: string
{
    case BaruDicatat = 'baru_dicatat';
    case DalamPemeriksaan = 'dalam_pemeriksaan';
    case MenungguPersetujuan = 'menunggu_persetujuan';
    case DalamPerbaikan = 'dalam_perbaikan';
    case SiapDiambil = 'siap_diambil';
    case Selesai = 'selesai';
    case Dibatalkan = 'dibatalkan';

    public function label(): string
    {
        return match ($this) {
            self::BaruDicatat => 'Baru Dicatat',
            self::DalamPemeriksaan => 'Dalam Pemeriksaan',
            self::MenungguPersetujuan => 'Menunggu Persetujuan',
            self::DalamPerbaikan => 'Dalam Perbaikan',
            self::SiapDiambil => 'Siap Diambil',
            self::Selesai => 'Selesai',
            self::Dibatalkan => 'Dibatalkan',
        };
    }

    /** Status terminal: nilai akses perangkat dikosongkan saat masuk (G1). */
    public function isTerminal(): bool
    {
        return $this === self::Selesai || $this === self::Dibatalkan;
    }
}
