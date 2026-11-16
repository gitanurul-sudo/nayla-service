<?php

namespace App\Modules\Customers\Support;

/**
 * Nomor WhatsApp pelanggan (keputusan D9 dan G3, Fase 3.2.1).
 *
 * - Hanya nomor HP/seluler Indonesia: awalan 08, 62, atau +62 yang langsung diikuti angka 8.
 *   Ditolak: nomor tanpa awalan Indonesia (mis. 81234567890), nomor luar negeri
 *   (mis. +60123456789), dan nomor telepon tetap (mis. 021…, +6221…).
 * - Bentuk database (kanonik): +62 diikuti nomor nasional berawalan 8, mis. +6281234567890.
 * - Bentuk tampilan: 08…, mis. 081234567890.
 * - Spasi dan tanda hubung pada input diabaikan.
 *
 * Kelas ini murni (tanpa database) agar aturan yang sama dipakai validasi,
 * penyimpanan, tampilan, dan pencarian.
 */
final class WhatsAppNumber
{
    /** Jumlah digit minimum dalam bentuk tampilan 08…. Dasar: batas minimal 8 digit Fase 3.1. */
    public const MIN_DISPLAY_DIGITS = 8;

    /**
     * Jumlah digit maksimum dalam bentuk tampilan 08…. Dasar: ITU-T E.164 membatasi nomor
     * internasional 15 digit termasuk kode negara (62 + 13 digit nasional = 0 + 13 digit).
     * Pengetatan batas panjang = G3a (OPEN).
     */
    public const MAX_DISPLAY_DIGITS = 14;

    private const CANONICAL_PATTERN = '/^\+628\d{6,12}$/';

    /**
     * Ubah input 08…, 62…, atau +62… menjadi bentuk kanonik +62….
     * Mengembalikan null bila nomor tidak memenuhi aturan G3.
     */
    public static function normalize(string $input): ?string
    {
        $compact = preg_replace('/[\s\-]+/u', '', trim($input)) ?? '';

        if (preg_match('/^(?:\+62|62|0)(8\d*)$/', $compact, $matches) !== 1) {
            return null;
        }

        $national = $matches[1];
        $displayDigits = strlen($national) + 1;

        if ($displayDigits < self::MIN_DISPLAY_DIGITS || $displayDigits > self::MAX_DISPLAY_DIGITS) {
            return null;
        }

        return '+62'.$national;
    }

    public static function isCanonical(string $value): bool
    {
        return preg_match(self::CANONICAL_PATTERN, $value) === 1;
    }

    /**
     * Bentuk tampilan 08…. Nilai yang belum kanonik (data lama sebelum migrasi)
     * ditampilkan apa adanya agar tidak ada nomor yang disembunyikan atau diubah diam-diam.
     */
    public static function display(string $stored): string
    {
        return self::isCanonical($stored) ? '0'.substr($stored, 3) : $stored;
    }

    /**
     * Digit untuk pencarian sebagian pada kolom kanonik. Awalan 0 (bentuk tampilan)
     * diganti 62 sehingga "0812" menemukan "+62812…"; potongan di tengah nomor
     * (mis. "3456") dicari apa adanya.
     */
    public static function searchDigits(string $keyword): string
    {
        $digits = preg_replace('/\D+/', '', $keyword) ?? '';

        return str_starts_with($digits, '0') ? '62'.substr($digits, 1) : $digits;
    }
}
