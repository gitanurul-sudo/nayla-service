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

    /** Label pendek untuk chip filter (label lengkap jadi tooltip). */
    public function shortLabel(): string
    {
        return match ($this) {
            self::BaruDicatat => 'Baru',
            self::DalamPemeriksaan => 'Pemeriksaan',
            self::MenungguPersetujuan => 'Menunggu',
            self::DalamPerbaikan => 'Perbaikan',
            self::SiapDiambil => 'Siap Diambil',
            self::Selesai => 'Selesai',
            self::Dibatalkan => 'Batal',
        };
    }

    /** Nada warna pill di UI staf (kelas CSS pill-{tone}). */
    public function tone(): string
    {
        return match ($this) {
            self::BaruDicatat => 'neutral',
            self::DalamPemeriksaan => 'info',
            self::MenungguPersetujuan => 'warning',
            self::DalamPerbaikan => 'purple',
            self::SiapDiambil => 'success',
            self::Selesai => 'neutral',
            self::Dibatalkan => 'danger',
        };
    }

    /** Ikon lucide untuk kartu ringkasan status. */
    public function icon(): string
    {
        return match ($this) {
            self::BaruDicatat => 'inbox',
            self::DalamPemeriksaan => 'search',
            self::MenungguPersetujuan => 'hourglass',
            self::DalamPerbaikan => 'wrench',
            self::SiapDiambil => 'package-check',
            self::Selesai => 'circle-check',
            self::Dibatalkan => 'circle-x',
        };
    }

    /** Langkah berikutnya untuk admin di daftar pesanan (CR-UJI-15); null bila sudah selesai/batal. */
    public function nextStep(): ?string
    {
        return match ($this) {
            self::BaruDicatat => 'Mulai diagnosis',
            self::DalamPemeriksaan => 'Selesaikan diagnosis',
            self::MenungguPersetujuan => 'Hubungi pelanggan untuk persetujuan',
            self::DalamPerbaikan => 'Selesaikan perbaikan',
            self::SiapDiambil => 'Kabari pelanggan untuk ambil',
            self::Selesai, self::Dibatalkan => null,
        };
    }

    /** Langkah berikutnya untuk akun Teknisi di antrean (CR-UJI-17). */
    public function technicianStep(): ?string
    {
        return match ($this) {
            self::BaruDicatat => 'Mulai diagnosis',
            self::DalamPemeriksaan => 'Selesaikan & kirim diagnosis',
            self::MenungguPersetujuan => 'Tunggu persetujuan pelanggan — jangan dikerjakan dulu',
            self::DalamPerbaikan => 'Kerjakan, catat sparepart, tandai selesai',
            self::SiapDiambil, self::Selesai, self::Dibatalkan => null,
        };
    }

    /** Status terminal: nilai akses perangkat dikosongkan saat masuk (G1). */
    public function isTerminal(): bool
    {
        return $this === self::Selesai || $this === self::Dibatalkan;
    }
}
