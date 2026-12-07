<?php

namespace App\Modules\Inventory\Queries;

use App\Modules\Inventory\Models\SparePart;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;

/**
 * Daftar katalog sparepart (global) + saldo cabang login (FR-ADM-INV-01/05).
 * Stok terkini tidak ikut filter tanggal. Tanpa cache: stok berubah tiap mutasi.
 */
final class SparePartList
{
    public const PER_PAGE = 20;

    /**
     * @return LengthAwarePaginator<int, SparePart>
     */
    public function paginate(string $keyword, ?int $categoryId, ?int $deviceModelId, bool $onlyLow = false): LengthAwarePaginator
    {
        return SparePart::query()
            ->with(['category:id,name', 'deviceModels:id,brand,name', 'branchBalance:id,spare_part_id,available'])
            ->when($keyword !== '', fn (Builder $query) => $this->matchKeyword($query, $keyword))
            ->when($categoryId, fn (Builder $query) => $query->where('spare_part_category_id', $categoryId))
            ->when($deviceModelId, fn (Builder $query) => $query->whereHas('deviceModels', fn (Builder $query) => $query->whereKey($deviceModelId)))
            ->when($onlyLow, fn (Builder $query) => $query->where('is_active', true)->where(fn (Builder $query) => $query
                ->whereDoesntHave('branchBalance', fn (Builder $query) => $query->where('available', '>', 0))
                ->orWhereHas('branchBalance', fn (Builder $query) => $query->whereColumn('stock_balances.available', '<=', 'spare_parts.min_stock'))))
            ->orderByDesc('is_active')
            ->orderBy('name')
            ->paginate(self::PER_PAGE)
            ->withQueryString();
    }

    /**
     * Tiap kata harus cocok di salah satu: nama, SKU, merek/kualitas, kategori, atau model HP yang terhubung.
     * "lcd y21" menemukan "LCD Y20/Y21/…"; "batre redmi note 10" menemukan baterai yang terhubung ke model itu.
     * Sebutan umum ikut dicari sebagai singkatan yang lazim di nama supplier (batre → batt, samsung → sm, …).
     */
    private function matchKeyword(Builder $query, string $keyword): void
    {
        $words = array_slice(array_values(array_filter(preg_split('/\s+/u', mb_strtolower($keyword)) ?: [])), 0, 8);

        foreach ($words as $word) {
            $aliases = array_values(array_diff(self::ALIASES[$word] ?? [], [$word]));

            $query->where(function (Builder $query) use ($word, $aliases) {
                if (mb_strlen($word) <= 2) {
                    // Kata pendek ("x", "11") juga harus utuh: "x" tidak boleh kena "MAX", "11" tidak kena "F711".
                    $whole = self::wholeWord($word);
                    $query->where('name', 'regexp', $whole)
                        ->orWhere('variant', 'regexp', $whole)
                        ->orWhereHas('deviceModels', fn (Builder $q) => $q->where('name', 'regexp', $whole));
                } else {
                    $like = '%'.addcslashes($word, '%_\\').'%';
                    $query->where('name', 'like', $like)
                        ->orWhere('sku', 'like', $like)
                        ->orWhere('variant', 'like', $like)
                        ->orWhereHas('category', fn (Builder $q) => $q->where('name', 'like', $like))
                        ->orWhereHas('deviceModels', fn (Builder $q) => $q->where('name', 'like', $like)
                            ->orWhere('brand', 'like', $like));
                }

                // Singkatan hanya cocok sebagai kata utuh: "ip" tidak boleh kena "FLIP".
                foreach ($aliases as $alias) {
                    $query->orWhere('name', 'regexp', self::wholeWord($alias));
                }
            });
        }
    }

    /** Pola REGEXP MySQL: kata utuh, tidak menempel huruf/angka lain (tanpa beda besar-kecil). */
    private static function wholeWord(string $word): string
    {
        return '(^|[^a-z0-9])'.preg_quote($word).'([^a-z0-9]|$)';
    }

    /** Sebutan sehari-hari → singkatan di nama barang dari supplier. */
    private const ALIASES = [
        'batre' => ['batt', 'baterai'], 'baterai' => ['batt'], 'battery' => ['batt', 'baterai'], 'batrai' => ['batt', 'baterai'],
        'layar' => ['lcd'], 'samsung' => ['sm'], 'iphone' => ['ip'], 'redmi' => ['rdm'], 'xiaomi' => ['xm', 'xmi'],
        'oppo' => ['opp'], 'realme' => ['rl'], 'infinix' => ['inf'], 'poco' => ['pc'], 'tecno' => ['tec'],
    ];
}
