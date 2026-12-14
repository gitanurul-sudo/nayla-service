<?php

namespace App\Modules\Inventory\PriceList;

use App\Modules\Inventory\Models\SparePart;

/**
 * Rapikan teks barang dari Excel supplier jadi nama katalog (CR-UJI-31). Aturannya sama dengan
 * import katalog pertama (7 Des 2026) supaya kunci baris lama tetap cocok: harga yang ikut di
 * nama dibuang ("@173,000", "12,500", "14,000 2pcs"), kualitas baterai dibuang dari nama, nama
 * dipotong agar muat (nama ≤ 120, nama · kualitas ≤ 150).
 */
final class PriceListName
{
    private const PRICE_TAIL = [
        '/\s*@\s*[\d.,]+\s*$/u',
        '/\s+\d{1,3}(?:[.,]\d{3})+(?:\s*\d+\s*pcs)?\s*$/iu',
        '/\s+\d+\s*pcs\s*$/iu',
    ];

    private const BATTERY_QUALITY = '/\s*\bORI\s*100\s*%?\s*(MAC\+)?|\s*\bORI\s*100A\b|\s*\bMAC\+/iu';

    private const EMOJI = '/[\x{10000}-\x{10FFFF}\x{2600}-\x{27BF}\x{FE0F}]/u';

    /**
     * @return array{full: string, name: string, variant: ?string} full = identitas baris (untuk kunci);
     *                                                             name/variant = nama rapi untuk barang baru
     */
    public static function make(string $sheet, string $rawName, ?string $rawVariant): array
    {
        $variant = null;
        if ($rawVariant !== null && trim($rawVariant) !== '') {
            $variant = (string) preg_replace('/\s*\+\s*(?=\w)/u', ' +', str_replace('·', '-', trim($rawVariant)));
            $variant = mb_substr($variant, 0, 80);
        }

        $name = self::stripVariant(self::clean($rawName, $sheet), $variant);
        $limit = $variant === null ? 120 : min(120, 150 - 3 - mb_strlen($variant));
        $name = self::fit($name, $limit);
        $full = SparePart::composeName($name, $variant);

        // Tampilan katalog (7 Des 2026): "MEETOO" pindah dari nama ke kualitas.
        if ($variant !== null && preg_match('/\s+MEETOO(?=\s|$)/iu', $name)) {
            $name = self::squash((string) preg_replace('/\s+MEETOO(?=\s|$)/iu', '', $name));
        } elseif ($variant === null && preg_match('/\s+MEETOO$/iu', $name)) {
            [$name, $variant] = [self::squash((string) preg_replace('/\s+MEETOO$/iu', '', $name)), 'MEETOO'];
        }

        return ['full' => $full, 'name' => $name, 'variant' => $variant];
    }

    private static function clean(string $name, string $sheet): string
    {
        $name = (string) preg_replace(self::EMOJI, '', str_replace('·', '-', $name));
        if (str_starts_with($sheet, 'BATRE')) {
            $name = (string) preg_replace(self::BATTERY_QUALITY, ' ', $name);
        }
        for ($i = 0; $i < 2; $i++) {
            foreach (self::PRICE_TAIL as $pattern) {
                $name = (string) preg_replace($pattern, '', $name);
            }
            if ($sheet === 'FLEX CHARGE IPHONE') {
                $name = (string) preg_replace('/\s+\d+(?:\.\d*)?\s*$/u', '', $name); // "ORI 40", "+IC 248."
            }
        }
        $name = (string) preg_replace('/\s*\/\s*/u', '/', $name);
        $name = trim(self::squash($name), ' -/');

        return mb_strtolower($name) === $name && mb_strtoupper($name) !== $name ? mb_strtoupper($name) : $name;
    }

    private static function stripVariant(string $name, ?string $variant): string
    {
        if ($variant === null) {
            return $name;
        }
        $stripped = (string) preg_replace('/(?<![A-Z0-9])'.preg_quote($variant, '/').'(?![A-Z0-9])/iu', ' ', $name);
        $stripped = (string) preg_replace('/\s*\/\s*/u', '/', self::squash($stripped));

        return mb_strlen($stripped) >= 6 ? $stripped : $name;
    }

    private static function fit(string $name, int $limit): string
    {
        if (mb_strlen($name) <= $limit) {
            return $name;
        }
        $cut = mb_substr($name, 0, $limit);
        $slash = mb_strrpos($cut, '/');
        if ($slash !== false && $slash > 20) {
            $cut = mb_substr($cut, 0, $slash);
        }

        return rtrim($cut, ' /(-');
    }

    private static function squash(string $text): string
    {
        return trim((string) preg_replace('/\s+/u', ' ', $text));
    }
}
