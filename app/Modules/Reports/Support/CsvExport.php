<?php

namespace App\Modules\Reports\Support;

use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Ekspor CSV tanpa package (OD-25). UTF-8 dengan BOM + pemisah titik koma agar langsung
 * terbaca benar di Excel berlokal Indonesia. Sel yang diawali = + - @ diberi apostrof
 * supaya tidak dieksekusi sebagai rumus (CSV injection).
 */
final class CsvExport
{
    /**
     * @param  list<string>  $header
     * @param  iterable<array<int, scalar|null>>  $rows
     */
    public static function download(string $filename, array $header, iterable $rows): StreamedResponse
    {
        return response()->streamDownload(function () use ($header, $rows) {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF");
            fputcsv($out, $header, ';', '"', '');
            foreach ($rows as $row) {
                fputcsv($out, array_map([self::class, 'cell'], $row), ';', '"', '');
            }
            fclose($out);
        }, $filename, ['Content-Type' => 'text/csv; charset=UTF-8', 'Cache-Control' => 'no-store']);
    }

    public static function cell(mixed $value): string|int
    {
        if (is_int($value)) {
            return $value;
        }

        $value = (string) $value;

        return $value !== '' && in_array($value[0], ['=', '+', '-', '@', "\t", "\r"], true) ? "'".$value : $value;
    }
}
