<?php

namespace App\Modules\Inventory\Requests;

use App\Modules\Inventory\Models\SparePart;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** Tambah/edit sparepart katalog global (FR-ADM-INV-01/07/11). Role dijaga middleware Admin. */
class SaveSparePartRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    protected function prepareForValidation(): void
    {
        $clean = fn ($value) => is_string($value) ? (preg_replace('/\s+/', ' ', trim($value)) ?: null) : $value;

        $this->merge([
            'name' => $clean($this->input('name')),
            'sku' => $clean($this->input('sku')),
            'is_active' => $this->boolean('is_active'),
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $current = $this->route('sparePart');
        $ignore = $current instanceof SparePart ? $current->getKey() : null;

        return [
            'name' => ['required', 'string', 'max:150', Rule::unique('spare_parts', 'name')->ignore($ignore)],
            'sku' => ['nullable', 'string', 'max:50', Rule::unique('spare_parts', 'sku')->ignore($ignore)],
            'spare_part_category_id' => ['required', 'integer', Rule::exists('spare_part_categories', 'id')->where('is_active', true)],
            'min_stock' => ['required', 'integer', 'min:0', 'max:100000'],
            'device_model_ids' => ['nullable', 'array', 'max:100'],
            'device_model_ids.*' => ['integer', 'distinct', Rule::exists('device_models', 'id')],
            'is_active' => ['boolean'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'name.required' => 'Nama sparepart wajib diisi.',
            'name.unique' => 'Nama sparepart sudah ada di katalog (termasuk yang nonaktif).',
            'sku.unique' => 'Kode/SKU sudah dipakai sparepart lain.',
            'spare_part_category_id.required' => 'Kategori wajib dipilih.',
            'spare_part_category_id.exists' => 'Kategori tidak valid atau nonaktif.',
        ];
    }

    /**
     * @return array{spare_part_category_id: int, name: string, sku: ?string, min_stock: int, is_active: bool}
     */
    public function sparePartData(): array
    {
        return $this->safe()->only(['spare_part_category_id', 'name', 'sku', 'min_stock', 'is_active']);
    }

    /** @return list<int> */
    public function deviceModelIds(): array
    {
        return array_values(array_map('intval', $this->validated('device_model_ids') ?? []));
    }
}
