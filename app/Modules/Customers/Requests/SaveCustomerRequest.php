<?php

namespace App\Modules\Customers\Requests;

use App\Modules\Customers\Models\Customer;
use Closure;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Validasi tambah/edit pelanggan. Otorisasi role ditegakkan middleware
 * role:admin pada grup route Admin (routes/web/admin.php).
 */
class SaveCustomerRequest extends FormRequest
{
    public const MIN_PHONE_DIGITS = 8;

    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    protected function prepareForValidation(): void
    {
        $name = $this->input('name');
        $address = $this->input('address');

        $this->merge([
            'name' => is_string($name) ? preg_replace('/\s+/', ' ', trim($name)) : $name,
            // Hanya string yang dirapikan; tipe lain (mis. array) dibiarkan agar ditolak rule 'string'.
            'address' => is_string($address) ? (trim($address) !== '' ? trim($address) : null) : $address,
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'min:2', 'max:100'],
            // Tidak unique: satu nomor boleh dipakai beberapa anggota keluarga.
            'phone' => [
                'required', 'string', 'max:20', 'regex:/^\+?[0-9][0-9 \-]{7,18}$/',
                // Regex mengizinkan spasi/tanda hubung; jumlah digit nyata dihitung terpisah.
                function (string $attribute, mixed $value, Closure $fail): void {
                    if (is_string($value) && strlen(preg_replace('/\D/', '', $value) ?? '') < self::MIN_PHONE_DIGITS) {
                        $fail('Nomor telepon minimal '.self::MIN_PHONE_DIGITS.' digit angka.');
                    }
                },
            ],
            'address' => ['nullable', 'string', 'max:500'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'name.required' => 'Nama pelanggan wajib diisi.',
            'name.min' => 'Nama pelanggan minimal 2 karakter.',
            'name.max' => 'Nama pelanggan maksimal 100 karakter.',
            'phone.required' => 'Nomor telepon wajib diisi.',
            'phone.max' => 'Nomor telepon maksimal 20 karakter.',
            'phone.regex' => 'Nomor telepon hanya boleh berisi angka, spasi, tanda hubung, dan awalan + (minimal 8 digit).',
            'address.max' => 'Alamat maksimal 500 karakter.',
        ];
    }

    /**
     * @return array{name: string, phone: string, address: ?string}
     */
    public function customerData(): array
    {
        $data = $this->validated();

        return [
            'name' => $data['name'],
            'phone' => Customer::normalizePhone($data['phone']),
            'address' => $data['address'] ?? null,
        ];
    }
}
