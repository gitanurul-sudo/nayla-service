<?php

namespace App\Modules\Repairs\Requests;

use Illuminate\Foundation\Http\FormRequest;

/** Form Simpan Pemakaian banyak baris (§14.4.4). Baris kosong diabaikan; sparepart tidak boleh dobel. */
class StorePartUsageRequest extends FormRequest
{
    public const MAX_ITEMS = 20;

    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    protected function prepareForValidation(): void
    {
        $items = [];
        foreach ((array) $this->input('items', []) as $row) {
            if (is_array($row) && (filled($row['spare_part_id'] ?? null) || filled($row['quantity'] ?? null))) {
                $items[] = ['spare_part_id' => $row['spare_part_id'] ?? null, 'quantity' => $row['quantity'] ?? null];
            }
        }

        $this->merge(['items' => $items]);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'items' => ['required', 'array', 'min:1', 'max:'.self::MAX_ITEMS],
            'items.*.spare_part_id' => ['required', 'integer', 'distinct'],
            'items.*.quantity' => ['required', 'integer', 'min:1', 'max:1000'],
            'batch_token' => ['required', 'uuid'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'items.required' => 'Pilih minimal satu sparepart.',
            'items.min' => 'Pilih minimal satu sparepart.',
            'items.*.spare_part_id.required' => 'Pilih sparepart di setiap baris yang diisi.',
            'items.*.spare_part_id.distinct' => 'Sparepart yang sama muncul dua kali. Gabungkan jumlahnya.',
            'items.*.quantity.required' => 'Jumlah wajib diisi.',
            'items.*.quantity.min' => 'Jumlah minimal 1.',
        ];
    }

    /**
     * @return list<array{spare_part_id: int, quantity: int}>
     */
    public function items(): array
    {
        return array_map(fn (array $row) => ['spare_part_id' => (int) $row['spare_part_id'], 'quantity' => (int) $row['quantity']], $this->validated('items'));
    }
}
