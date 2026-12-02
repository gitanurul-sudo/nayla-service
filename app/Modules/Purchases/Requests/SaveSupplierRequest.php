<?php

namespace App\Modules\Purchases\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** Tambah/ubah supplier global (OD-16). Nama unik, termasuk supplier nonaktif. */
class SaveSupplierRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    protected function prepareForValidation(): void
    {
        $clean = fn (mixed $value) => is_string($value) ? (preg_replace('/\s+/', ' ', trim($value)) ?: null) : $value;

        $this->merge([
            'name' => $clean($this->input('name')),
            'phone' => $clean($this->input('phone')),
            'address' => $clean($this->input('address')),
            'note' => $clean($this->input('note')),
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:100', Rule::unique('suppliers', 'name')->ignore($this->route('supplier'))],
            'phone' => ['nullable', 'string', 'max:20', 'regex:/^[0-9+\-\s()]+$/'],
            'address' => ['nullable', 'string', 'max:255'],
            'note' => ['nullable', 'string', 'max:500'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'name.unique' => 'Supplier dengan nama ini sudah ada (termasuk yang nonaktif).',
            'phone.regex' => 'Nomor telepon hanya boleh angka, spasi, +, -, dan tanda kurung.',
        ];
    }
}
