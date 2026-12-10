<?php

namespace App\Modules\Inventory\Requests;

use App\Modules\Inventory\Models\SparePart;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Kualitas baru dari barang yang sudah ada (CR-UJI-12), mis. LCD IP 11 kualitas "OLED ZY": nama
 * barang, kategori, dan tipe HP disalin dari sparepart asal; yang diisi hanya kualitas (+ modal).
 */
class StoreVariantRequest extends FormRequest
{
    use NormalizesPrices;

    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    protected function prepareForValidation(): void
    {
        $variant = preg_replace('/\s+/', ' ', trim((string) $this->input('variant'))) ?: null;
        $source = $this->route('sparePart');

        $this->merge([
            'variant' => $variant,
            'full_name' => $variant !== null && $source instanceof SparePart ? SparePart::composeName($source->baseName(), $variant) : null,
        ]);
        $this->normalizePrices();
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'variant' => ['required', 'string', 'max:80', 'not_regex:/·/u'],
            'full_name' => ['nullable', 'string', 'max:150', Rule::unique('spare_parts', 'name')],
            'cost_price' => $this->priceRules()['cost_price'],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'variant.required' => 'Tulis nama kualitas barunya.',
            'variant.not_regex' => 'Kualitas tidak boleh memakai tanda "·".',
            'full_name.unique' => 'Kualitas ini sudah ada untuk barang tersebut. Cari lalu pilih saja.',
            'full_name.max' => 'Nama + kualitas terlalu panjang (maks 150 karakter).',
        ] + $this->priceMessages();
    }
}
