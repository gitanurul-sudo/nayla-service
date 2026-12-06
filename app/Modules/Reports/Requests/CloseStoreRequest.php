<?php

namespace App\Modules\Reports\Requests;

use Illuminate\Foundation\Http\FormRequest;

/** Tutup Toko (Slice 12C, 2b): total uang di laci + modal kembalian; catatan & alasan dicek service. */
class CloseStoreRequest extends FormRequest
{
    public const MAX_AMOUNT = 1000000000;

    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        $money = fn ($value) => is_string($value) && trim($value) !== '' ? preg_replace('/\D/', '', $value) : $value;
        $text = fn ($value) => is_string($value) ? (trim(preg_replace('/\s+/u', ' ', $value) ?? '') ?: null) : null;

        $this->merge([
            'drawer_total' => $money($this->input('drawer_total')),
            'opening_float' => $money($this->input('opening_float')),
            'note' => $text($this->input('note')),
            'reason' => $text($this->input('reason')),
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'drawer_total' => ['required', 'integer', 'min:0', 'max:'.self::MAX_AMOUNT],
            'opening_float' => ['required', 'integer', 'min:0', 'lte:drawer_total'],
            'note' => ['nullable', 'string', 'max:500'],
            'reason' => ['nullable', 'string', 'min:5', 'max:500'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'drawer_total.required' => 'Isi total uang di laci.',
            'opening_float.required' => 'Isi modal kembalian (0 bila tidak ada).',
            'opening_float.lte' => 'Modal kembalian tidak boleh lebih besar dari total uang di laci.',
            'reason.min' => 'Alasan tutup ulang minimal 5 karakter.',
        ];
    }
}
