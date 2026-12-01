<?php

namespace App\Modules\Orders\Enums;

/** Tahap foto pesanan (D2, G14, G14a). Di 3.2 hanya `penerimaan`. */
enum PhotoStage: string
{
    case Penerimaan = 'penerimaan';
    case Diagnosis = 'diagnosis';
    case Proses = 'proses';
    case Setelah = 'setelah';

    public function label(): string
    {
        return match ($this) {
            self::Penerimaan => 'Penerimaan',
            self::Diagnosis => 'Diagnosis',
            self::Proses => 'Proses',
            self::Setelah => 'Setelah Perbaikan',
        };
    }
}
