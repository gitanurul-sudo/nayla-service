<?php

namespace App\Modules\Purchases\Imports;

use App\Modules\Inventory\Models\DeviceModel;
use App\Modules\Inventory\Models\SparePart;
use App\Modules\Inventory\Models\SparePartCategory;
use App\Modules\Inventory\Models\StockMovement;

/**
 * Periksa baris import (Slice 13B) tanpa menyimpan apa pun. Hasilnya dipakai pratinjau dan, bila
 * tanpa error (keputusan 3a), oleh StockImportService.
 *
 * - Sparepart dicocokkan lewat nama lengkap "Nama · Merek" (huruf besar/kecil diabaikan); belum ada →
 *   dibuat (2a). Data katalog sparepart yang sudah ada tidak diubah; tipe HP hanya ditambahkan.
 *   Pengecualian CR-UJI-9: kolom harga yang DIISI memperbarui harga katalog (modal = Harga modal).
 * - Tipe HP yang belum ada dibuat (1a): kata pertama = merek ("Samsung A15" → Samsung / A15).
 * - Mode stok_awal: baris dengan jumlah, untuk sparepart yang sudah punya riwayat stok di cabang ini,
 *   dilewati (bukan error). Mode barang_datang: jumlah wajib, jadi satu pembelian bertanggal.
 */
final class StockImportPlan
{
    public const MODE_INITIAL = 'stok_awal';

    public const MODE_PURCHASE = 'barang_datang';

    public const MAX_QUANTITY = 100000;

    public const MAX_COST = 1000000000;

    /**
     * @param  list<array{line: int, values: array<string, mixed>}>  $rawRows
     * @return array{rows: list<array<string, mixed>>, error_count: int, summary: array<string, int>}
     */
    public function build(array $rawRows, string $mode): array
    {
        $categories = SparePartCategory::query()->active()->get(['id', 'name'])
            ->keyBy(fn (SparePartCategory $c) => mb_strtolower($c->name));
        $parts = SparePart::query()->get(['id', 'name', 'sku', 'is_active'])
            ->keyBy(fn (SparePart $p) => mb_strtolower($p->name));
        $skus = SparePart::query()->whereNotNull('sku')->pluck('id', 'sku')
            ->mapWithKeys(fn ($id, $sku) => [mb_strtolower((string) $sku) => $id]);
        $models = DeviceModel::query()->get(['id', 'brand', 'name'])
            ->keyBy(fn (DeviceModel $m) => mb_strtolower($m->label()));
        // Sparepart yang sudah punya mutasi di cabang ini (scope cabang StockMovement).
        $stocked = StockMovement::query()->distinct()->pluck('spare_part_id')->flip();

        $seenNames = [];
        $seenSkus = [];
        $rows = [];

        foreach ($rawRows as $raw) {
            $v = $raw['values'];
            $errors = [];

            $name = $this->text($v['name'] ?? null);
            $variant = $this->text($v['variant'] ?? null);
            if ($name === null) {
                $errors[] = 'Nama barang kosong.';
            } elseif (mb_strlen($name) > 120) {
                $errors[] = 'Nama barang maks 120 karakter.';
            }
            if ($variant !== null && mb_strlen($variant) > 80) {
                $errors[] = 'Merek/kualitas maks 80 karakter.';
            }
            if (str_contains((string) $name.(string) $variant, '·')) {
                $errors[] = 'Nama dan merek tidak boleh memakai tanda "·".';
            }

            $fullName = $name === null ? null : SparePart::composeName($name, $variant);
            if ($fullName !== null && mb_strlen($fullName) > 150) {
                $errors[] = 'Nama + merek terlalu panjang (maks 150 karakter).';
            }
            $key = $fullName === null ? null : mb_strtolower($fullName);
            if ($key !== null && isset($seenNames[$key])) {
                $errors[] = "Dobel dengan baris {$seenNames[$key]}.";
            } elseif ($key !== null) {
                $seenNames[$key] = $raw['line'];
            }

            $existing = $key === null ? null : $parts->get($key);

            $categoryName = $this->text($v['category'] ?? null);
            $category = $categoryName === null ? null : $categories->get(mb_strtolower($categoryName));
            if ($existing === null && $categoryName === null) {
                $errors[] = 'Kategori kosong.';
            } elseif ($existing === null && $category === null) {
                $errors[] = "Kategori \"{$categoryName}\" tidak ada. Pilih: ".$categories->pluck('name')->sort()->implode(', ').'.';
            }

            $sku = $this->text($v['sku'] ?? null);
            if ($existing === null && $sku !== null) {
                $skuKey = mb_strtolower($sku);
                if (mb_strlen($sku) > 50) {
                    $errors[] = 'SKU maks 50 karakter.';
                } elseif ($skus->has($skuKey)) {
                    $errors[] = "SKU \"{$sku}\" sudah dipakai sparepart lain.";
                } elseif (isset($seenSkus[$skuKey])) {
                    $errors[] = "SKU dobel dengan baris {$seenSkus[$skuKey]}.";
                } else {
                    $seenSkus[$skuKey] = $raw['line'];
                }
            }

            $minStock = $this->integer($v['min_stock'] ?? null, 'Stok min', 0, self::MAX_QUANTITY, $errors) ?? 2;
            $quantity = $this->integer($v['quantity'] ?? null, 'Jumlah', 0, self::MAX_QUANTITY, $errors);
            $unitCost = $this->money($v['unit_cost'] ?? null, $errors, 'Harga modal');
            $prices = array_filter([
                'cost_price' => $unitCost,
                'install_price' => $this->money($v['install_price'] ?? null, $errors, 'Harga pasang'),
                'install_price_min' => $this->money($v['install_price_min'] ?? null, $errors, 'Harga pasang terendah'),
                'shop_price' => $this->money($v['shop_price'] ?? null, $errors, 'Harga toko'),
            ], fn ($price) => $price !== null);
            if (isset($prices['install_price'], $prices['install_price_min']) && $prices['install_price_min'] > $prices['install_price']) {
                $errors[] = 'Harga pasang terendah lebih tinggi dari harga pasang.';
            }

            [$modelLabels, $newModels] = $this->models($v['models'] ?? null, $models, $errors);

            $stock = 'none';
            if ($mode === self::MODE_PURCHASE) {
                if (($quantity ?? 0) < 1) {
                    $errors[] = 'Jumlah wajib diisi (minimal 1) untuk barang datang.';
                }
                if ($unitCost === null) {
                    $errors[] = 'Harga modal wajib diisi untuk barang datang.';
                }
                $stock = 'purchase';
            } elseif (($quantity ?? 0) > 0) {
                $stock = $existing !== null && $stocked->has($existing->id) ? 'skip' : 'initial';
                if ($stock === 'initial' && $unitCost === null) {
                    $errors[] = 'Harga modal wajib diisi bila ada stok awal.';
                }
            }
            if ($existing !== null && ! $existing->is_active && $stock !== 'none' && $stock !== 'skip') {
                $errors[] = 'Sparepart ini nonaktif. Aktifkan dulu di katalog.';
            }

            $rows[] = [
                'line' => $raw['line'],
                'name' => $name,
                'variant' => $variant,
                'full_name' => $fullName,
                'part_id' => $existing?->id,
                'category_id' => $category?->id,
                'category' => $category->name ?? $categoryName,
                'sku' => $existing === null ? $sku : null,
                'min_stock' => $minStock,
                'models' => $modelLabels,
                'new_models' => $newModels,
                'quantity' => $quantity ?? 0,
                'unit_cost' => $unitCost,
                'prices' => $prices,
                'stock' => $stock,
                'errors' => $errors,
            ];
        }

        $valid = array_filter($rows, fn (array $r) => $r['errors'] === []);

        return [
            'rows' => $rows,
            'error_count' => count($rows) - count($valid),
            'summary' => [
                'rows' => count($rows),
                'new_parts' => count(array_filter($valid, fn (array $r) => $r['part_id'] === null)),
                'new_models' => count(array_unique(array_merge([], ...array_column($valid, 'new_models')))),
                'priced' => count(array_filter($valid, fn (array $r) => $r['prices'] !== [])),
                'stocked' => count(array_filter($valid, fn (array $r) => in_array($r['stock'], ['initial', 'purchase'], true))),
                'skipped' => count(array_filter($valid, fn (array $r) => $r['stock'] === 'skip')),
                'quantity' => array_sum(array_map(fn (array $r) => in_array($r['stock'], ['initial', 'purchase'], true) ? $r['quantity'] : 0, $valid)),
                'cost' => array_sum(array_map(fn (array $r) => in_array($r['stock'], ['initial', 'purchase'], true) ? $r['quantity'] * (int) $r['unit_cost'] : 0, $valid)),
            ],
        ];
    }

    private function text(mixed $value): ?string
    {
        if ($value === null || is_array($value) || is_object($value)) {
            return null;
        }
        if (is_float($value) && floor($value) === $value) {
            $value = (int) $value; // SKU angka dari Excel: 123.0 → "123"
        }
        $clean = preg_replace('/\s+/u', ' ', trim((string) $value));

        return $clean === '' || $clean === null ? null : $clean;
    }

    /** @param list<string> $errors */
    private function integer(mixed $value, string $label, int $min, int $max, array &$errors): ?int
    {
        if ($value === null || $value === '') {
            return null;
        }
        if (is_float($value) && floor($value) === $value) {
            $value = (int) $value;
        }
        if (is_string($value) && preg_match('/^\d+$/', str_replace(['.', ' '], '', trim($value)))) {
            $value = (int) str_replace(['.', ' '], '', trim($value));
        }
        if (! is_int($value) || $value < $min || $value > $max) {
            $errors[] = "{$label} harus angka bulat {$min}–".number_format($max, 0, ',', '.').'.';

            return null;
        }

        return $value;
    }

    /**
     * Rupiah: angka Excel, atau teks "150.000" / "Rp 150.000" / "150000".
     *
     * @param  list<string>  $errors
     */
    private function money(mixed $value, array &$errors, string $label = 'Harga modal'): ?int
    {
        if ($value === null || $value === '') {
            return null;
        }
        if (is_int($value) || is_float($value)) {
            $amount = (int) round($value);
        } else {
            $clean = preg_replace('/^rp\.?\s*/i', '', trim((string) $value)) ?? '';
            $clean = preg_replace('/[.,]00$/', '', str_replace(' ', '', $clean)) ?? '';
            if (! preg_match('/^\d{1,3}([.,]\d{3})*$|^\d+$/', $clean)) {
                $errors[] = "{$label} harus angka rupiah, mis. 150000.";

                return null;
            }
            $amount = (int) preg_replace('/\D/', '', $clean);
        }
        if ($amount < 0 || $amount > self::MAX_COST) {
            $errors[] = "{$label} di luar batas.";

            return null;
        }

        return $amount;
    }

    /**
     * @param  \Illuminate\Support\Collection<string, DeviceModel>  $known
     * @param  list<string>  $errors
     * @return array{0: list<string>, 1: list<string>}
     */
    private function models(mixed $value, $known, array &$errors): array
    {
        $text = $this->text($value);
        if ($text === null) {
            return [[], []];
        }

        $labels = [];
        $new = [];
        foreach (preg_split('/\s*[,;\n]\s*/u', $text) ?: [] as $label) {
            $label = trim($label);
            if ($label === '') {
                continue;
            }
            $model = $known->get(mb_strtolower($label));
            if ($model !== null) {
                $labels[] = $model->label();

                continue;
            }
            $parts = explode(' ', $label, 2);
            if (count($parts) < 2) {
                $errors[] = "Tipe HP \"{$label}\" harus merek + tipe, mis. \"Samsung A15\".";

                continue;
            }
            if (mb_strlen($parts[0]) > 50 || mb_strlen($parts[1]) > 100) {
                $errors[] = "Tipe HP \"{$label}\" terlalu panjang.";

                continue;
            }
            $labels[] = $label;
            $new[] = $label;
        }

        return [array_values(array_unique($labels)), array_values(array_unique($new))];
    }
}
