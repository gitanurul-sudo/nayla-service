<?php

namespace App\Modules\Diagnosis\Enums;

/**
 * Enam status diagnosis (G11b, §7.2), terpisah dari status pesanan.
 * Disetujui Admin != pelanggan menyetujui harga (itu Slice 3B).
 */
enum DiagnosisStatus: string
{
    case BelumDimulai = 'belum_dimulai';
    case SedangDiagnosis = 'sedang_diagnosis';
    case DraftTersimpan = 'draft_tersimpan';
    case MenungguReview = 'menunggu_review';
    case PerluRevisi = 'perlu_revisi';
    case Disetujui = 'disetujui';

    public function label(): string
    {
        return match ($this) {
            self::BelumDimulai => 'Belum Dimulai',
            self::SedangDiagnosis => 'Sedang Diagnosis',
            self::DraftTersimpan => 'Draft Tersimpan',
            self::MenungguReview => 'Menunggu Review Admin',
            self::PerluRevisi => 'Diagnosis Perlu Revisi',
            self::Disetujui => 'Diagnosis Disetujui',
        };
    }

    /** Nada warna pill (kelas CSS pill-{tone}). */
    public function tone(): string
    {
        return match ($this) {
            self::BelumDimulai => 'neutral',
            self::SedangDiagnosis, self::DraftTersimpan => 'info',
            self::MenungguReview => 'warning',
            self::PerluRevisi => 'danger',
            self::Disetujui => 'success',
        };
    }

    /** Fase draft bersama: Teknisi & Admin boleh mengisi/menyimpan. */
    public function isEditableDraft(): bool
    {
        return in_array($this, [self::SedangDiagnosis, self::DraftTersimpan, self::PerluRevisi], true);
    }
}
