<?php

namespace App\Modules\Inventory\PriceList;

use App\Modules\Inventory\Models\SparePart;
use App\Modules\Inventory\Models\SparePartCategory;
use Illuminate\Support\Collection;

/**
 * Bandingkan isi Excel supplier dengan katalog (CR-UJI-31), tanpa menyimpan apa pun:
 * - changed: barang terhubung yang harganya beda;  same: jumlah yang tidak berubah;
 * - new: baris yang belum terhubung. Saran "sama dengan" hanya dari barang kategori sama yang
 *   tidak sedang dipakai baris lain di file ini (belum terhubung / barisnya hilang dari Excel),
 *   jadi barang saudara (warna/kualitas lain) tidak ikut tertimpa;
 * - missing: barang terhubung yang barisnya tidak ada lagi di Excel dan tidak disarankan untuk
 *   baris baru (hanya dilaporkan);
 * - doubles: barang yang sama di beberapa sheet (BATRE IPHONE & BATRE MAC+) dengan harga beda.
 *   Nama katalog unik, jadi semua baris memakai harga SATU baris (aturan Owner 14 Des 2026):
 *   pilihan pengguna; kalau belum memilih, baris yang harganya berubah (= yang baru diperbarui).
 *   "Berubah" dibanding file sebelumnya (ingatan price_list_doubles, 15 Des 2026) supaya upload
 *   ulang tidak membalik pilihan; barang tanpa ingatan dibanding katalog. Tidak ada yang berubah =
 *   sheet yang dipakai terakhir. Lebih dari satu baris berubah dengan harga beda = harus dipilih,
 *   sebelum dipilih harga barang itu tidak diubah;
 * - twins: baris yang tidak dipakai karena namanya sudah dipakai barang lain (lihat splitTwins).
 */
final class SupplierPriceListPlan
{
    public const DECISION_NEW = 'new';

    public const DECISION_LINK = 'link';

    public const DECISION_SKIP = 'skip';

    /**
     * @param  list<array{key: string, sheet: string, line: int, category: string, name: string, variant: ?string, prices: array<string, int>}>  $rows
     * @param  array<string, string>  $picks  id barang dobel → kunci baris yang harganya dipakai
     * @return array{changed: list<array<string, mixed>>, same: int, new: list<array<string, mixed>>, doubles: list<array<string, mixed>>, twins: list<array<string, mixed>>, missing: list<array{id: int, name: string}>, memories: array<int, array<string, mixed>>}
     */
    public function build(array $rows, array $picks = []): array
    {
        $fileKeys = array_flip(array_column($rows, 'key'));
        $columns = ['id', 'spare_part_category_id', 'name', 'price_list_key', 'price_list_doubles', 'is_active', ...SparePart::PRICE_FIELDS];
        $linked = SparePart::query()->whereNotNull('price_list_key')->get($columns)->keyBy('price_list_key');
        [$rows, $doubles, $memories] = $this->resolveDoubles($rows, $picks, $linked);

        $changed = $new = [];
        $same = 0;
        foreach ($rows as $row) {
            $part = $linked->get($row['key']);
            if ($part === null) {
                $new[] = $row;

                continue;
            }

            $change = self::change($part, $row);
            if ($change === null) {
                $same++;

                continue;
            }
            $changed[] = $change + ['double' => ! empty($row['double'])];
        }

        $missing = $linked->reject(fn (SparePart $part) => isset($fileKeys[$part->price_list_key]) || ! $part->is_active)
            ->sortBy('name')->map(fn (SparePart $part) => ['id' => $part->id, 'name' => $part->name])->values()->all();

        $new = $this->withSuggestions($new, $fileKeys);
        [$new, $twins] = $this->splitTwins($new, $rows);
        $suggested = array_flip(array_filter(array_map(fn (array $row) => $row['suggestion']['id'] ?? null, $new)));
        $missing = array_values(array_filter($missing, fn (array $part) => ! isset($suggested[$part['id']])));

        return ['changed' => $changed, 'same' => $same, 'new' => $new, 'doubles' => $doubles, 'twins' => $twins, 'missing' => $missing, 'memories' => $memories];
    }

    /**
     * Barang bernama sama di beberapa sheet: semua barisnya memakai harga satu baris (lihat doc kelas).
     * Harga asli tiap baris disimpan di own_prices.
     *
     * @param  list<array<string, mixed>>  $rows
     * @param  array<string, string>  $picks
     * @param  Collection<string, SparePart>  $linked
     * @return array{0: list<array<string, mixed>>, 1: list<array<string, mixed>>, 2: array<int, array<string, mixed>>}  2 = ingatan baru per barang (disimpan saat harga disimpan)
     */
    private function resolveDoubles(array $rows, array $picks, $linked): array
    {
        $groups = [];
        foreach ($rows as $i => $row) {
            $groups[mb_strtolower(SparePart::composeName($row['name'], $row['variant']))][] = $i;
        }
        $groups = array_filter($groups, fn (array $indexes) => count($indexes) > 1);
        if ($groups === []) {
            return [$rows, [], []];
        }

        $byName = SparePart::query()->whereIn('name', array_keys($groups))->get(['id', 'name', 'price_list_key', 'price_list_doubles', ...SparePart::PRICE_FIELDS])
            ->keyBy(fn (SparePart $part) => mb_strtolower($part->name));

        $doubles = $memories = [];
        foreach ($groups as $name => $indexes) {
            $part = $linkedRow = null;
            foreach ($indexes as $i) {
                if ($part === null && ($part = $linked->get($rows[$i]['key'])) !== null) {
                    $linkedRow = $rows[$i];
                }
            }
            $part ??= $byName->get($name);
            // Ingatan dari penyimpanan terakhir: harga tiap sheet di file sebelumnya + sheet yang dipakai.
            $memory = $part?->price_list_doubles;
            $seen = is_array($memory['seen'] ?? null) ? $memory['seen'] : [];

            $options = [];
            foreach ($indexes as $i) {
                $key = $rows[$i]['key'];
                $sig = self::signature($rows[$i]['prices']);
                $options[$key] = [
                    'key' => $key, 'sheet' => $rows[$i]['sheet'], 'line' => $rows[$i]['line'], 'prices' => $rows[$i]['prices'],
                    // Ada ingatan: berubah = beda dengan file sebelumnya. Belum ada: beda dengan katalog.
                    'changed' => isset($seen[$key])
                        ? self::signature((array) $seen[$key]) !== $sig
                        : $part === null || self::target($part, $rows[$i]['prices']) !== [],
                    'since' => isset($seen[$key]) ? 'file' : 'catalog',
                    'sig' => $sig,
                ];
            }

            $first = array_key_first($options);
            $id = sha1($name);
            if (count(array_unique(array_column($options, 'sig'))) === 1) {
                $chosen = $first; // harga sama di semua sheet: tidak perlu ditanya
            } else {
                $remembered = is_string($memory['pick'] ?? null) && isset($options[$memory['pick']]) ? $memory['pick'] : null;
                $changed = array_filter($options, fn (array $option) => $option['changed']);
                $auto = match (true) {
                    $changed === [] => $remembered ?? ($part?->price_list_key !== null && isset($options[$part->price_list_key]) ? $part->price_list_key : $first),
                    count(array_unique(array_column($changed, 'sig'))) === 1 => array_key_first($changed),
                    default => null,
                };
                $pick = $picks[$id] ?? null;
                $chosen = $pick !== null && isset($options[$pick]) ? $pick : $auto;
                $doubles[] = [
                    'id' => $id, 'part_id' => $part?->id, 'name' => $part->name ?? SparePart::composeName($rows[$indexes[0]]['name'], $rows[$indexes[0]]['variant']),
                    'current' => $part?->only(SparePart::PRICE_FIELDS), 'options' => array_values($options), 'auto' => $auto, 'chosen' => $chosen,
                    'remembered' => $remembered, 'linked' => $linkedRow !== null,
                    // Perubahan harga kalau sheet ini dipilih (null = sama dengan katalog): pratinjau
                    // menukar baris "Harga berubah" langsung di layar saat pilihan diganti.
                    'alternatives' => $linkedRow === null ? [] : array_map(
                        fn (array $option) => self::change($part, ['key' => $linkedRow['key'], 'sheet' => $option['sheet'], 'line' => $option['line'], 'prices' => $option['prices']]),
                        $options,
                    ),
                ];
            }
            if ($part !== null && $chosen !== null) {
                $memories[$part->id] = ['pick' => $chosen, 'seen' => array_map(fn (array $option) => $option['prices'], $options)];
            }

            foreach ($indexes as $i) {
                $rows[$i]['own_prices'] = $rows[$i]['prices'];
                $rows[$i]['prices'] = $chosen !== null ? $options[$chosen]['prices'] : [];
                $rows[$i]['double'] = true;
            }
        }

        return [$rows, $doubles, $memories];
    }

    /**
     * Pisahkan baris baru yang namanya sudah ada di katalog (tanpa saran "sama dengan") atau sudah
     * dipakai baris baru lain di atasnya.
     *
     * @param  list<array<string, mixed>>  $new
     * @param  list<array<string, mixed>>  $rows  semua baris file
     * @return array{0: list<array<string, mixed>>, 1: list<array<string, mixed>>}
     */
    private function splitTwins(array $new, array $rows): array
    {
        $names = array_column(array_filter($new, fn (array $row) => $row['suggestion'] === null), 'full');
        if ($names === []) {
            return [$new, []];
        }

        $existing = SparePart::query()->whereIn('name', $names)->get(['id', 'name', 'price_list_key'])->keyBy(fn (SparePart $part) => mb_strtolower($part->name));
        $where = array_column($rows, null, 'key');
        $keep = $twins = $firstNew = [];
        foreach ($new as $row) {
            $name = mb_strtolower($row['full']);
            $part = $row['suggestion'] === null ? $existing->get($name) : null;
            if ($part !== null) {
                $source = $where[$part->price_list_key] ?? null;
                $twins[] = $row + ['twin' => ['name' => $part->name, 'source' => $source !== null ? $source['sheet'].' baris '.$source['line'] : null]];
            } elseif ($row['suggestion'] === null && isset($firstNew[$name])) {
                $twins[] = $row + ['twin' => ['name' => $row['full'], 'source' => $firstNew[$name]]];
            } else {
                $firstNew[$name] ??= $row['sheet'].' baris '.$row['line'];
                $keep[] = $row;
            }
        }

        return [$keep, $twins];
    }

    /**
     * Harga yang akan ditulis: hanya kolom yang terisi di Excel dan beda dengan katalog. Harga
     * terendah lama dikosongkan bila jadi lebih tinggi dari harga pasang baru.
     *
     * @param  array<string, int>  $prices
     * @return array<string, ?int>
     */
    public static function target(SparePart $part, array $prices): array
    {
        if (isset($prices['install_price']) && ! array_key_exists('install_price_min', $prices)
            && $part->install_price_min !== null && $part->install_price_min > $prices['install_price']) {
            $prices['install_price_min'] = null;
        }

        return array_filter($prices, fn (?int $value, string $field) => $part->getAttribute($field) !== $value, ARRAY_FILTER_USE_BOTH);
    }

    /**
     * Baris "Harga berubah" untuk satu barang terhubung, atau null bila harganya sama dengan katalog.
     *
     * @param  array{key: string, sheet: string, line: int, prices: array<string, ?int>}  $row
     * @return array<string, mixed>|null
     */
    private static function change(SparePart $part, array $row): ?array
    {
        $after = self::target($part, $row['prices']);
        if ($after === []) {
            return null;
        }

        return [
            'key' => $row['key'], 'sheet' => $row['sheet'], 'line' => $row['line'],
            'part_id' => $part->id, 'part_name' => $part->name, 'prices' => $row['prices'],
            'before' => array_intersect_key($part->only(SparePart::PRICE_FIELDS), $after),
            'current' => $part->only(SparePart::PRICE_FIELDS),
            'after' => $after,
            'direction' => self::direction($part, $after),
        ];
    }

    /** Sidik harga satu baris: urutan kolom tidak berpengaruh. */
    private static function signature(array $prices): string
    {
        ksort($prices);

        return serialize(array_map(fn ($value) => $value === null ? null : (int) $value, $prices));
    }

    /** @param array<string, ?int> $after */
    private static function direction(SparePart $part, array $after): string
    {
        $field = array_key_exists('install_price', $after) ? 'install_price' : (array_key_exists('shop_price', $after) ? 'shop_price' : 'cost_price');
        if (! array_key_exists($field, $after) || $part->getAttribute($field) === null) {
            return 'filled';
        }

        return $after[$field] > $part->getAttribute($field) ? 'up' : ($after[$field] < $part->getAttribute($field) ? 'down' : 'other');
    }

    /**
     * @param  list<array<string, mixed>>  $rows
     * @param  array<string, int>  $fileKeys
     * @return list<array<string, mixed>>
     */
    private function withSuggestions(array $rows, array $fileKeys): array
    {
        if ($rows === []) {
            return [];
        }

        $categories = SparePartCategory::query()->pluck('id', 'name');
        $candidates = SparePart::query()
            ->whereIn('spare_part_category_id', $categories->only(array_unique(array_column($rows, 'category')))->values())
            ->where('is_active', true)
            ->get(['id', 'spare_part_category_id', 'name', 'variant', 'price_list_key'])
            ->reject(fn (SparePart $part) => $part->price_list_key !== null && isset($fileKeys[$part->price_list_key]))
            ->groupBy('spare_part_category_id');

        $taken = [];
        foreach ($rows as $i => $row) {
            $full = SparePart::composeName($row['name'], $row['variant']);
            $rows[$i]['full'] = $full;
            $rows[$i]['category_id'] = $categories->get($row['category']);

            $best = null;
            foreach ($candidates->get($rows[$i]['category_id'], collect()) as $part) {
                $match = isset($taken[$part->id]) ? null : self::match($part, $row['name'], $row['variant']);
                if ($match !== null && ($best === null || $match['rank'] < $best['rank'])) {
                    $best = ['id' => $part->id, 'name' => $part->name] + $match;
                }
            }

            if ($best !== null) {
                $taken[$best['id']] = true;
            }
            $rows[$i]['suggestion'] = $best;
            $rows[$i]['default'] = $best !== null ? self::DECISION_LINK : ($rows[$i]['category_id'] !== null ? self::DECISION_NEW : self::DECISION_SKIP);
        }

        return $rows;
    }

    /**
     * Barang lama dianggap sama hanya bila kualitasnya sama dan: namanya sama, atau semua kata nama
     * yang pendek ada di nama yang panjang (tipe HP ditambah / dikurangi). Kualitas beda atau satu
     * kode beda (Y91 vs Y99) = barang lain, tidak disarankan.
     *
     * @return array{rank: int, reason: string}|null
     */
    private static function match(SparePart $part, string $name, ?string $variant): ?array
    {
        $lower = fn (?string $text) => mb_strtolower(trim((string) $text));
        [$base, $partBase] = [$lower($name), $lower($part->baseName())];
        $sameVariant = $lower($variant) === $lower($part->variant);

        if (! $sameVariant) {
            return null; // kualitas beda = barang beda (MEETOO ≠ MEETOO OLED)
        }
        if ($base === $partBase) {
            return ['rank' => 0, 'reason' => 'Nama sama'];
        }

        $words = fn (string $text) => array_values(array_unique(preg_split('/[\s\/]+/u', $text, -1, PREG_SPLIT_NO_EMPTY) ?: []));
        [$a, $b] = [$words($base), $words($partBase)];
        [$short, $long] = count($a) <= count($b) ? [$a, $b] : [$b, $a];

        return count($short) >= 3 && array_diff($short, $long) === []
            ? ['rank' => 2 + count($long) - count($short), 'reason' => 'Tipe HP ditambah/dikurangi']
            : null;
    }
}
