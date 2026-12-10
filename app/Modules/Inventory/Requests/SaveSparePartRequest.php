<?php

namespace App\Modules\Inventory\Requests;

use App\Modules\Inventory\Models\SparePart;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** Tambah/edit sparepart katalog global (FR-ADM-INV-01/07/11). Role dijaga middleware Admin. */
class SaveSparePartRequest extends FormRequest
{
    use NormalizesPrices;

    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    protected function prepareForValidation(): void
    {
        $clean = fn ($value) => is_string($value) ? (preg_replace('/\s+/', ' ', trim($value)) ?: null) : $value;

        $name = $clean($this->input('name'));
        $variant = $clean($this->input('variant'));

        $this->merge([
            'name' => $name,
            'variant' => $variant,
            // Nama lengkap unik (nama barang + merek/kualitas, Slice 13A). Kunci terpisah agar input
            // "name" yang dikembalikan saat error tetap nama barang saja.
            'full_name' => $name === null ? null : SparePart::composeName($name, $variant),
            'sku' => $clean($this->input('sku')),
            'is_active' => $this->boolean('is_active'),
        ]);

        $this->normalizePrices();
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $current = $this->route('sparePart');
        $ignore = $current instanceof SparePart ? $current->getKey() : null;

        return [
            'name' => ['required', 'string', 'max:120', 'not_regex:/·/u'],
            'variant' => ['nullable', 'string', 'max:80', 'not_regex:/·/u'],
            'full_name' => ['nullable', 'string', 'max:150', Rule::unique('spare_parts', 'name')->ignore($ignore)],
            'sku' => ['nullable', 'string', 'max:50', Rule::unique('spare_parts', 'sku')->ignore($ignore)],
            'spare_part_category_id' => ['required', 'integer', Rule::exists('spare_part_categories', 'id')->where('is_active', true)],
            'min_stock' => ['required', 'integer', 'min:0', 'max:100000'],
            'device_model_ids' => ['nullable', 'array', 'max:100'],
            'device_model_ids.*' => ['integer', 'distinct', Rule::exists('device_models', 'id')],
            'is_active' => ['boolean'],
        ] + $this->priceRules();
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'name.required' => 'Nama sparepart wajib diisi.',
            'name.not_regex' => 'Nama tidak boleh memakai tanda "·".',
            'variant.not_regex' => 'Merek/kualitas tidak boleh memakai tanda "·".',
            'full_name.unique' => 'Sparepart dengan nama dan merek/kualitas ini sudah ada di katalog (termasuk yang nonaktif).',
            'full_name.max' => 'Nama + merek/kualitas terlalu panjang (maks 150 karakter).',
            'sku.unique' => 'Kode/SKU sudah dipakai sparepart lain.',
            'spare_part_category_id.required' => 'Kategori wajib dipilih.',
            'spare_part_category_id.exists' => 'Kategori tidak valid atau nonaktif.',
        ] + $this->priceMessages();
    }

    /**
     * @return array{spare_part_category_id: int, name: string, variant: ?string, sku: ?string, min_stock: int, is_active: bool}
     */
    public function sparePartData(): array
    {
        $data = $this->safe()->only(['spare_part_category_id', 'variant', 'sku', 'min_stock', 'is_active']);

        return ['name' => (string) $this->validated('full_name')] + $data;
    }

    /** @return list<int> */
    public function deviceModelIds(): array
    {
        return array_values(array_map('intval', $this->validated('device_model_ids') ?? []));
    }
}
