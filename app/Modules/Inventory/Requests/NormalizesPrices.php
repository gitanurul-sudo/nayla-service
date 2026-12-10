<?php

namespace App\Modules\Inventory\Requests;

use App\Modules\Inventory\Models\SparePart;

/**
 * Harga katalog (CR-UJI-9) di form: "Rp 150.000" / "150.000" / "150000" → 150000; kosong = belum diisi.
 * Hanya field yang dikirim yang diubah (harga toko tidak tampil di toko tanpa jual lepas).
 */
trait NormalizesPrices
{
    /** Batas harga satuan (Rp 100 juta) — mencegah salah ketik nol berlebih. */
    public const MAX_PRICE = 100_000_000;

    protected function normalizePrices(): void
    {
        foreach (SparePart::PRICE_FIELDS as $field) {
            $raw = $this->input($field);
            if (is_string($raw) || is_int($raw)) {
                $digits = preg_replace('/\D+/', '', (string) $raw);
                $this->merge([$field => $digits === '' ? null : $digits]);
            }
        }
    }

    /** @return array<string, list<string>> */
    protected function priceRules(): array
    {
        $rule = ['nullable', 'integer', 'min:0', 'max:'.self::MAX_PRICE];

        return [
            'cost_price' => $rule,
            'shop_price' => $rule,
            'install_price' => $rule,
            'install_price_min' => [...$rule, 'lte:install_price'],
        ];
    }

    /** @return array<string, string> */
    protected function priceMessages(): array
    {
        return [
            '*.max' => 'Angka terlalu besar.',
            'install_price_min.lte' => 'Harga terendah tidak boleh lebih tinggi dari harga pasang normal.',
        ];
    }

    /** @return array<string, int|null> */
    public function prices(): array
    {
        $present = array_values(array_filter(SparePart::PRICE_FIELDS, fn (string $field) => $this->exists($field)));

        return array_map(fn ($v) => $v === null ? null : (int) $v, $this->safe()->only($present) + array_fill_keys($present, null));
    }
}
