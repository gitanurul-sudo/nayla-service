<?php

namespace App\Modules\Purchases\Imports;

use OpenSpout\Common\Exception\IOException;
use OpenSpout\Reader\CSV\Options as CsvOptions;
use OpenSpout\Reader\CSV\Reader as CsvReader;
use OpenSpout\Reader\ReaderInterface;
use OpenSpout\Reader\XLSX\Reader as XlsxReader;
use Throwable;

/**
 * Baca file import stok (Slice 13B, keputusan 4b): .xlsx atau .csv (koma / titik koma, UTF-8 atau
 * ANSI dari Excel Indonesia). Hanya sheet pertama. Baris judul = baris tidak kosong pertama; judul
 * kolom dikenali longgar ("Merek/Kualitas", "merek", "Kualitas" → variant).
 */
final class StockImportFile
{
    public const MAX_ROWS = 1000;

    /** Judul kolom (huruf kecil, tanpa spasi/simbol) → kunci internal. */
    private const HEADERS = [
        'nama' => 'name', 'namabarang' => 'name', 'namasparepart' => 'name',
        'kategori' => 'category',
        'merek' => 'variant', 'merk' => 'variant', 'kualitas' => 'variant', 'merekkualitas' => 'variant', 'merkkualitas' => 'variant',
        'tipehp' => 'models', 'tipehpcocok' => 'models', 'modelhp' => 'models', 'cocokuntuk' => 'models',
        'sku' => 'sku', 'kode' => 'sku', 'kodesku' => 'sku',
        'stokmin' => 'min_stock', 'stokminimum' => 'min_stock', 'min' => 'min_stock',
        'hargamodal' => 'unit_cost', 'harga' => 'unit_cost', 'modal' => 'unit_cost',
        // CR-UJI-9: harga katalog (opsional). Kosong = harga lama tidak diubah.
        'hargapasang' => 'install_price', 'hargauser' => 'install_price', 'hargajual' => 'install_price',
        'hargapasangterendah' => 'install_price_min', 'hargaterendah' => 'install_price_min', 'hargapasangmin' => 'install_price_min',
        'hargatoko' => 'shop_price', 'hargatokoitc' => 'shop_price', 'hargaitc' => 'shop_price',
        'jumlah' => 'quantity', 'qty' => 'quantity', 'stokawal' => 'quantity', 'stok' => 'quantity', 'stokawaljumlah' => 'quantity',
    ];

    /**
     * @return list<array{line: int, values: array<string, mixed>}>
     *
     * @throws StockImportException
     */
    public function read(string $path, string $extension): array
    {
        $reader = $this->reader($path, strtolower($extension));

        try {
            $reader->open($path);
            $columns = null;
            $rows = [];

            foreach ($reader->getSheetIterator() as $sheet) {
                $line = 0;
                foreach ($sheet->getRowIterator() as $row) {
                    $line++;
                    $cells = array_map(fn ($value) => is_string($value) ? trim($value) : $value, $row->toArray());
                    if ($this->blank($cells)) {
                        continue;
                    }

                    if ($columns === null) {
                        $columns = $this->columns($cells);

                        continue;
                    }

                    $values = [];
                    foreach ($columns as $index => $key) {
                        $values[$key] = $cells[$index] ?? null;
                    }
                    $rows[] = ['line' => $line, 'values' => $values];

                    if (count($rows) > self::MAX_ROWS) {
                        throw new StockImportException('Maksimal '.self::MAX_ROWS.' baris per file. Pecah jadi beberapa file.');
                    }
                }
                break; // sheet pertama saja (sheet "Petunjuk" di template diabaikan)
            }
        } catch (StockImportException $e) {
            throw $e;
        } catch (Throwable) {
            throw new StockImportException('File tidak bisa dibaca. Pastikan formatnya .xlsx atau .csv dari template.');
        } finally {
            $reader->close();
        }

        if ($columns === null) {
            throw new StockImportException('File kosong.');
        }
        if ($rows === []) {
            throw new StockImportException('Belum ada baris data di bawah judul kolom.');
        }

        return $rows;
    }

    private function reader(string $path, string $extension): ReaderInterface
    {
        if ($extension === 'xlsx') {
            return new XlsxReader;
        }

        $sample = (string) file_get_contents($path, false, null, 0, 64 * 1024);
        $firstLine = strtok(preg_replace('/^\xEF\xBB\xBF/', '', $sample) ?? '', "\r\n") ?: '';

        return new CsvReader(new CsvOptions(
            FIELD_DELIMITER: substr_count($firstLine, ';') > substr_count($firstLine, ',') ? ';' : ',',
            ENCODING: mb_check_encoding($sample, 'UTF-8') ? 'UTF-8' : 'Windows-1252',
        ));
    }

    /**
     * @param  array<int, mixed>  $cells
     * @return array<int, string>
     */
    private function columns(array $cells): array
    {
        $columns = [];
        foreach ($cells as $index => $title) {
            $normalized = preg_replace('/[^a-z]/', '', strtolower((string) $title));
            $key = self::HEADERS[$normalized] ?? null;
            if ($key !== null && ! in_array($key, $columns, true)) {
                $columns[$index] = $key;
            }
        }

        $missing = array_diff(['name', 'category'], $columns);
        if ($missing !== []) {
            throw new StockImportException('Kolom wajib tidak ditemukan: '.implode(', ', array_map(
                fn (string $key) => $key === 'name' ? 'Nama barang' : 'Kategori', $missing,
            )).'. Pakai template yang disediakan.');
        }

        return $columns;
    }

    /** @param array<int, mixed> $cells */
    private function blank(array $cells): bool
    {
        foreach ($cells as $cell) {
            if ($cell !== null && $cell !== '') {
                return false;
            }
        }

        return true;
    }
}
