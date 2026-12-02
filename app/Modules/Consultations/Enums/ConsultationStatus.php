<?php

namespace App\Modules\Consultations\Enums;

/** Status konsultasi (§16.8, CONSULT-01). Sudah dihubungi tidak kembali ke belum. */
enum ConsultationStatus: string
{
    case BelumDihubungi = 'belum_dihubungi';
    case SudahDihubungi = 'sudah_dihubungi';

    public function label(): string
    {
        return match ($this) {
            self::BelumDihubungi => 'Belum Dihubungi',
            self::SudahDihubungi => 'Sudah Dihubungi',
        };
    }
}
