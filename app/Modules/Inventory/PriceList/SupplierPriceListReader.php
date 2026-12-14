<?php

namespace App\Modules\Inventory\PriceList;

use App\Modules\Inventory\Models\SparePart;
use OpenSpout\Reader\XLSX\Options as XlsxOptions;
use OpenSpout\Reader\XLSX\Reader as XlsxReader;
use Throwable;

/**
 * Baca Excel daftar harga supplier ("NAYLA SPAREPART <tanggal>.xlsx", CR-UJI-31): satu sheet per
 * jenis barang. Pembaca hanya mengambil teks; arti angka ditentukan per kolom:
 * - kolom dengan judul jelas: GROSIR = modal, TOKO ITC/NITC/HARGA ITC = toko, USER/PASANG = pasang
 *   ("280/250" = normal / terendah). BATRE 100A: HARGA 1/2 yang kecil = modal, yang besar = toko.
 *   FLEXIBLE BOARD & UI CHARGE: hanya harga toko (aturan Owner 10 Des 2026);
 * - kolom yang artinya ditetapkan Owner per sheet (14 Des 2026), lihat COLUMN_ROLES;
 * - kolom berangka tanpa judul jelas (HARGA, kolom tanpa judul, angka "@173,000" di nama) = perlu
 *   dipilih: pengguna memilih artinya di pratinjau; bawaan diabaikan.
 * Baris dobel (barang + kualitas sama di sheet yang sama) memakai baris paling atas.
 */
final class SupplierPriceListReader
{
    public const MAX_ROWS = 5000;

    /** Pilihan arti kolom yang tidak jelas. */
    public const ROLES = ['cost_price', 'shop_price', 'install_price'];

    /**
     * Arti kolom per sheet dari Owner (14 Des 2026), menang atas judul kolom. ignored = tidak dipakai.
     * FLEX CHARGE IPHONE: "harga s" = harga sparepart (toko); angka di akhir nama tidak dipakai.
     * BATRE MAC+: HARGA = modal, HARGA 1 = toko, HARGA 2 tidak dipakai (tidak ada kolomnya di katalog).
     * FLEXIBLE ON OFF IP: modal apa adanya ("14,000 2pcs" = 14.000). Z FOLDFLIP: HARGA 2 = toko.
     * LEM LCD, BATRE OG SUPER (angka "@173,000" di nama) & IPAD: belum jelas → barang tetap masuk, harga
     * dikosongkan, diisi Owner di katalog. HOUSING IPHONE: modal.
     */
    private const COLUMN_ROLES = [
        'FLEX CHARGE IPHONE' => [2 => 'shop_price'],
        'BATRE MAC+' => [1 => 'cost_price', 2 => 'shop_price', 3 => 'ignored'],
        'FLEXIBLE ON OFF IP' => [1 => 'cost_price'],
        'FLEXIBLE Z FOLDFLIP' => [2 => 'ignored', 3 => 'shop_price', 4 => 'install_price'],
        'LEM LCD' => [1 => 'ignored'],
        'HOUSING IPHONE' => [1 => 'cost_price'],
        'BATRE OG SUPER' => [self::NAME_PRICE_COLUMN => 'ignored'],
        'IPAD' => [1 => 'ignored', 2 => 'ignored', 3 => 'ignored', 4 => 'ignored'],
    ];

    /** Kolom 0 = angka yang tertulis di nama barang ("batt og super iphone x@153,500"). */
    public const NAME_PRICE_COLUMN = 0;

    /**
     * sheet (huruf besar) → [kategori, kualitas: kolom (int) | teks tetap | null, aturan].
     * all = judul jelas dipakai; shop = hanya harga toko; pair = HARGA 1/2 → modal/toko;
     * zfold = SKU di kolom A, nama di kolom B; ipad = tiap kolom = barang lain per model iPad.
     */
    private const SHEETS = [
        'VIVO' => ['LCD/Layar', 1, 'all'],
        'INFHINIX' => ['LCD/Layar', 1, 'all'],
        'SAMSUNG' => ['LCD/Layar', 1, 'all'],
        'XIAOMI' => ['LCD/Layar', 1, 'all'],
        'LCD IPHONE' => ['LCD/Layar', 1, 'all'],
        'OPPO' => ['LCD/Layar', 1, 'all'],
        'BATRE IPHONE' => ['Baterai', 1, 'all'],
        'BATRE 100A' => ['Baterai', '100A', 'pair'],
        'BATRE MAC+' => ['Baterai', 'MAC+', 'all'],
        'BATRE OG SUPER' => ['Baterai', 'OG SUPER', 'all'],
        'FLEX FLASH LIGHT IPHONE' => ['Kamera', null, 'all'],
        'FLEX CHARGE IPHONE' => ['Konektor Cas', null, 'all'],
        'FLEXIBLE SPEAKER+SENSOR IPHONE' => ['Speaker/Mic', null, 'all'],
        'BACKGLASS IPHONE' => ['Backglass', null, 'all'],
        'FLEXIBLE ON OFF IP' => ['Tombol Luar', null, 'all'],
        'FINGERPRINT' => ['Fingerprint', null, 'all'],
        'LEM LCD' => ['Lem', null, 'all'],
        'HOUSING IPHONE' => ['Housing', null, 'all'],
        'FLEXIBLE BOARD' => ['Konektor Cas', null, 'shop'],
        'UI CHARGE' => ['Konektor Cas', null, 'shop'],
        'FLEXIBLE Z FOLDFLIP' => ['LCD/Layar', null, 'zfold'],
        'IPAD' => [null, null, 'ipad'],
    ];

    /** IPAD: kolom → [awalan nama, kategori]. */
    private const IPAD_COLUMNS = [1 => ['LCD', 'LCD/Layar'], 2 => ['BATT', 'Baterai'], 3 => ['TOUCHSCREEN', 'LCD/Layar'], 4 => ['FLEX CHARGE', 'Konektor Cas']];

    /** Judul kolom yang artinya jelas. */
    private const HEADERS = [
        'GROSIR' => 'cost', 'MODAL' => 'cost',
        'TOKO ITC' => 'shop', 'TOKO NITC' => 'shop', 'HARGA ITC' => 'shop',
        'USER' => 'install', 'PASANG' => 'install', '+ PASANG' => 'install', '+PASANG' => 'install',
        'HARGA 1' => 'h1', 'HARGA 2' => 'h2',
    ];

    /** Kata di baris judul (bukan barang). */
    private const HEADER_WORDS = ['GROSIR', 'HARGA', 'HARGA 1', 'HARGA 2', 'KWALITAS', 'TOKO ITC', 'TOKO NITC', 'USER', 'MODAL', 'BARANG', '+ PASANG', 'PASANG', 'HARGA ITC'];

    private const HEADER_NAMES = ['BATT 100A', 'BATT MAC+', 'BATTRE TYPE', 'LIST HOUSING IPHONE'];

    /**
     * @return array{rows: list<array<string, mixed>>, columns: list<array<string, mixed>>, skipped_sheets: list<string>, duplicates: list<array<string, mixed>>, notes: list<string>}
     *
     * @throws SupplierPriceListException
     */
    public function read(string $path): array
    {
        $reader = new XlsxReader(new XlsxOptions(SHOULD_PRESERVE_EMPTY_ROWS: true)); // nomor baris = nomor di Excel
        $rows = $skipped = $notes = $duplicates = $columns = $seen = [];

        try {
            $reader->open($path);
            foreach ($reader->getSheetIterator() as $sheet) {
                $title = mb_strtoupper(trim($sheet->getName()));
                $config = self::SHEETS[$title] ?? null;
                if ($config === null) {
                    $skipped[] = trim($sheet->getName());

                    continue;
                }
                [$category, $variantSource, $rule] = $config;

                $header = null; // kolom → teks judul
                $lastName = null;
                $line = 0;
                $items = [];
                foreach ($sheet->getRowIterator() as $row) {
                    $line++;
                    $cells = array_pad(array_map(self::text(...), $row->toArray()), 6, null);
                    foreach ($this->itemsOf($rule, $cells, $variantSource, $category, $header, $lastName) as $item) {
                        $items[] = $item + ['line' => $line];
                    }
                }

                foreach ($items as $item) {
                    $name = PriceListName::make($title, $item['name'], $item['variant']);
                    $key = sha1($title.'|'.mb_strtolower($name['full']));
                    if (isset($seen[$key])) {
                        $first = $seen[$key];
                        $duplicates[] = [
                            'sheet' => $title, 'line' => $item['line'], 'first_line' => $first['line'], 'name' => $name['full'],
                            'differs' => self::squash($first['cells']) !== self::squash($item['cells']), 'kept' => $first['cells'], 'skipped' => $item['cells'],
                        ];

                        continue;
                    }
                    $seen[$key] = ['line' => $item['line'], 'cells' => $item['cells']];

                    $rows[] = [
                        'key' => $key, 'sheet' => $title, 'line' => $item['line'], 'category' => $item['category'],
                        'name' => $name['name'], 'variant' => $name['variant'], 'cells' => $item['cells'],
                    ];
                    foreach ($item['cells'] as $col => $text) {
                        $id = $title.'|'.$col;
                        $columns[$id] ??= [
                            'id' => $id, 'sheet' => $title, 'col' => $col,
                            'label' => $col === self::NAME_PRICE_COLUMN ? 'Angka di nama barang' : ($header[$col] ?? 'Kolom '.chr(65 + $col)),
                            'role' => self::COLUMN_ROLES[$title][$col] ?? $this->role($rule, $header[$col] ?? null, $col), 'samples' => [], 'count' => 0,
                        ];
                        $columns[$id]['count']++;
                        if (count($columns[$id]['samples']) < 3) {
                            $columns[$id]['samples'][] = ['name' => $name['full'], 'value' => $text];
                        }
                    }
                    if (count($rows) > self::MAX_ROWS) {
                        throw new SupplierPriceListException('File terlalu besar (lebih dari '.self::MAX_ROWS.' barang).');
                    }
                }

                if ($header === null && in_array($rule, ['shop', 'pair'], true)) {
                    $notes[] = "Sheet {$title}: judul kolom (GROSIR/TOKO/USER) tidak ketemu, harga tidak dibaca.";
                }
            }
        } catch (SupplierPriceListException $e) {
            throw $e;
        } catch (Throwable) {
            throw new SupplierPriceListException('File tidak bisa dibaca. Pastikan file .xlsx daftar harga dari supplier.');
        } finally {
            $reader->close();
        }

        if ($rows === []) {
            throw new SupplierPriceListException('Tidak ada barang yang terbaca. Pastikan ini file daftar harga supplier (sheet VIVO, SAMSUNG, OPPO, ...).');
        }

        return ['rows' => $rows, 'columns' => array_values($columns), 'skipped_sheets' => $skipped, 'duplicates' => $duplicates, 'notes' => $notes];
    }

    /**
     * Barang dari satu baris Excel (0, 1, atau beberapa untuk IPAD). Baris judul mengisi $header.
     *
     * @param  array<int, ?string>  $cells
     * @param  array<int, string>|null  $header
     * @return list<array{name: string, variant: ?string, category: string, cells: array<int, string>}>
     */
    private function itemsOf(string $rule, array $cells, string|int|null $variantSource, ?string $category, ?array &$header, ?string &$lastName): array
    {
        $upper = array_map(fn ($c) => mb_strtoupper((string) $c), $cells);

        if ($rule === 'ipad') {
            if ($cells[0] === null) {
                $labels = array_filter(array_slice($cells, 1, 4, true));
                if ($labels !== []) {
                    $header ??= $labels;
                }

                return [];
            }
            $model = (string) preg_replace('/^TAB\s+/u', '', $cells[0]);
            $model = str_starts_with(mb_strtoupper($model), 'IPAD') ? $model : 'IPAD '.$model;
            $items = [];
            foreach (self::IPAD_COLUMNS as $col => [$prefix, $itemCategory]) {
                if ($cells[$col] !== null) {
                    $items[] = ['name' => "{$prefix} {$model}", 'variant' => null, 'category' => $itemCategory, 'cells' => $this->numbers($cells, [$col])];
                }
            }

            return $items;
        }

        if ($rule === 'zfold') {
            if ($cells[1] === null || $cells[0] === null || in_array($upper[1], self::HEADER_WORDS, true)) {
                if (array_intersect(array_slice($upper, 2, 3, true), self::HEADER_WORDS) !== []) {
                    $header ??= array_filter(array_slice($cells, 2, 3, true));
                }

                return [];
            }

            return [['name' => $cells[1], 'variant' => null, 'category' => (string) $category, 'cells' => $this->numbers($cells, [2, 3, 4])]];
        }

        $name = $cells[0] !== null && preg_match('/[A-Za-z]/', $cells[0]) ? $cells[0] : null;
        if (array_intersect(array_slice($upper, 1, 4, true), self::HEADER_WORDS) !== [] || in_array(mb_strtoupper((string) $name), self::HEADER_NAMES, true)) {
            $header ??= array_filter(array_slice($cells, 1, 5, true), fn ($c) => $c !== null && in_array(mb_strtoupper($c), self::HEADER_WORDS, true));

            return [];
        }

        $variant = is_string($variantSource) ? $variantSource : ($variantSource !== null ? $cells[$variantSource] : null);
        if ($name !== null) {
            $lastName = $name;
        } elseif ($variant !== null && $lastName !== null) {
            $name = $lastName; // baris lanjutan: kualitas lain dari barang di atasnya
        } else {
            return [];
        }

        $numbers = $this->numbers($cells, array_values(array_diff([1, 2, 3, 4, 5], is_int($variantSource) ? [$variantSource] : [])));
        if ($cells[0] === $name && preg_match('/@\s*([\d.,]+)\s*$/u', $name, $m)) {
            $numbers = [self::NAME_PRICE_COLUMN => $m[1]] + $numbers;
        }

        return [['name' => $name, 'variant' => $variant, 'category' => (string) $category, 'cells' => $numbers]];
    }

    /**
     * @param  array<int, ?string>  $cells
     * @param  list<int>  $columns
     * @return array<int, string> hanya sel yang berisi angka
     */
    private function numbers(array $cells, array $columns): array
    {
        $out = [];
        foreach ($columns as $col) {
            if ($cells[$col] !== null && preg_match('/\d/', $cells[$col])) {
                $out[$col] = $cells[$col];
            }
        }

        return $out;
    }

    /** Arti kolom dari judulnya; null = perlu dipilih pengguna; 'ignored' = sengaja tidak dipakai. */
    private function role(string $rule, ?string $label, int $col): ?string
    {
        $role = $label === null ? null : (self::HEADERS[mb_strtoupper($label)] ?? null);

        return match (true) {
            $col === self::NAME_PRICE_COLUMN, $role === null => null,
            $rule === 'shop' => $role === 'shop' ? 'shop_price' : 'ignored',
            $role === 'h1', $role === 'h2' => $rule === 'pair' ? $role : null,
            $role === 'cost' => 'cost_price',
            $role === 'shop' => 'shop_price',
            default => 'install_price',
        };
    }

    /**
     * Isian harga dari pratinjau (kunci baris → kolom harga → teks) jadi angka; "" = harga itu dikosongkan.
     *
     * @param  array<string, mixed>  $posted
     * @return array<string, array<string, int|null>>
     */
    public static function edits(array $posted): array
    {
        $edits = [];
        foreach ($posted as $key => $fields) {
            if (! is_string($key) || ! is_array($fields)) {
                continue;
            }
            foreach (array_intersect_key($fields, array_flip(SparePart::PRICE_FIELDS)) as $field => $value) {
                $edits[$key][$field] = $value === null || $value === '' ? null : (int) $value;
            }
        }

        return $edits;
    }

    /**
     * Timpa harga hasil baca dengan isian pengguna (null = dikosongkan, tidak diubah di katalog).
     *
     * @param  list<array<string, mixed>>  $rows  hasil priced()
     * @param  array<string, array<string, int|null>>  $edits
     * @return list<array<string, mixed>>
     */
    public static function withEdits(array $rows, array $edits): array
    {
        foreach ($rows as $i => $row) {
            foreach ($edits[$row['key']] ?? [] as $field => $value) {
                if ($value === null) {
                    unset($rows[$i]['prices'][$field]);
                } else {
                    $rows[$i]['prices'][$field] = $value;
                }
            }
        }

        return $rows;
    }

    /**
     * Harga per barang dari teks sel + arti kolom (judul jelas atau pilihan pengguna).
     *
     * @param  array<string, mixed>  $read  hasil read()
     * @param  array<string, string>  $choices  id kolom → cost_price | shop_price | install_price | ignore
     * @return list<array<string, mixed>> baris + 'prices' (hanya harga yang terisi)
     */
    public static function priced(array $read, array $choices): array
    {
        $roles = [];
        foreach ($read['columns'] as $column) {
            $choice = $choices[$column['id']] ?? null;
            $roles[$column['id']] = $column['role'] ?? (in_array($choice, self::ROLES, true) ? $choice : null);
        }

        return array_map(function (array $row) use ($roles) {
            $values = [];
            foreach ($row['cells'] as $col => $text) {
                $role = $roles[$row['sheet'].'|'.$col] ?? null;
                if ($role !== null && $role !== 'ignored') {
                    $values[$role] ??= $text;
                }
            }

            $prices = [];
            [$h1, $h2] = [self::number($values['h1'] ?? null), self::number($values['h2'] ?? null)];
            if ($h1 !== null && $h2 !== null) {
                [$prices['cost_price'], $prices['shop_price']] = [min($h1, $h2), max($h1, $h2)];
            } elseif ($h1 !== null || $h2 !== null) {
                $prices['cost_price'] = $h1 ?? $h2;
            }
            foreach (['cost_price', 'shop_price'] as $field) {
                $value = self::number($values[$field] ?? null);
                if ($value !== null) {
                    $prices[$field] = $value;
                }
            }
            $install = self::installPrices($values['install_price'] ?? null);
            if ($install !== null) {
                $prices['install_price'] = $install[0];
                if ($install[1] !== null) {
                    $prices['install_price_min'] = $install[1]; // satu angka saja = harga terendah lama tidak disentuh
                }
            }

            return $row + ['prices' => $prices];
        }, $read['rows']);
    }

    /**
     * "110" → 110.000; "110,000 5" → 110.000; "35000" → 35.000; "1.2" → 1.200.000; "950 (1SET)" → 950.000.
     * Harga per paket ditulis dalam rupiah penuh: "2,500 2pcs" → 2.500 (bukan 2.500.000).
     */
    public static function number(?string $text): ?int
    {
        if ($text === null || ! preg_match('/^(\d{1,3}(?:[,.]\d{3})+(?!\d)|\d+(?:\.\d+)?)/', trim($text), $m)) {
            return null;
        }
        $value = preg_match('/[,.]\d{3}$/', $m[1]) ? (float) preg_replace('/[,.]/', '', $m[1]) : (float) $m[1];
        if ($value <= 0) {
            return null;
        }
        if (preg_match('/\d\s*pcs\b/iu', $text)) {
            return (int) round($value);
        }
        if ($value < 10) {
            $value *= 1_000_000;
        } elseif ($value < 5000) {
            $value *= 1000;
        }

        return (int) round($value);
    }

    /** "280/250" → [280.000, 250.000]; "250" → [250.000, null]. */
    public static function installPrices(?string $text): ?array
    {
        if ($text === null) {
            return null;
        }
        $values = array_values(array_filter(array_map(self::number(...), preg_split('/\s*\/\s*/', $text) ?: [])));
        if ($values === []) {
            return null;
        }

        return [max($values), count($values) > 1 ? min($values) : null];
    }

    /**
     * Isi sel tanpa spasi, untuk membandingkan baris dobel ("280 / 250" = "280/250").
     *
     * @param  array<int, string>  $cells
     * @return array<int, string>
     */
    private static function squash(array $cells): array
    {
        return array_map(fn (string $text) => (string) preg_replace('/\s+/u', '', $text), $cells);
    }

    private static function text(mixed $value): ?string
    {
        if ($value === null || is_array($value) || is_object($value) && ! method_exists($value, '__toString')) {
            return null;
        }
        if (is_float($value) && floor($value) === $value) {
            $value = (int) $value;
        }
        $text = trim((string) preg_replace('/\s+/u', ' ', (string) $value));

        return $text === '' ? null : $text;
    }
}
