<?php

namespace App\Modules\Customers\Requests;

use App\Modules\Customers\Models\Customer;
use App\Modules\Customers\Queries\CustomersByPhone;
use App\Modules\Customers\Support\WhatsAppNumber;
use Closure;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

/**
 * Validasi tambah/edit pelanggan. Otorisasi role ditegakkan middleware
 * role:admin pada grup route Admin (routes/web/admin.php).
 *
 * Nomor WhatsApp (D9, G3): hanya nomor HP/seluler Indonesia berawalan 08, 62, +62
 * yang diikuti angka 8; disimpan +628…. Telepon tetap dan nomor luar negeri ditolak.
 * Nomor yang sudah dipakai profil lain boleh disimpan, tetapi wajib dikonfirmasi
 * Admin saat menambah profil (H3) atau saat mengganti nomor profil (H3a).
 */
class SaveCustomerRequest extends FormRequest
{
    public const MIN_PHONE_DIGITS = WhatsAppNumber::MIN_DISPLAY_DIGITS;

    /**
     * Field konfirmasi H3/H3a. Nilainya adalah nomor kanonik yang diperingatkan,
     * sehingga konfirmasi tidak berlaku bila nomor diganti lagi ke nomor lain.
     */
    public const CONFIRM_FIELD = 'confirm_shared_phone';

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
            // Tidak unique: satu nomor boleh dipakai beberapa profil (N1, N2).
            'phone' => [
                'required', 'string', 'max:20', 'regex:/^\+?[0-9][0-9 \-]{7,18}$/',
                // Regex mengizinkan spasi/tanda hubung; jumlah digit nyata dan awalan dicek terpisah.
                function (string $attribute, mixed $value, Closure $fail): void {
                    if (! is_string($value)) {
                        return;
                    }

                    if (strlen(preg_replace('/\D/', '', $value) ?? '') < self::MIN_PHONE_DIGITS) {
                        $fail('Nomor telepon minimal '.self::MIN_PHONE_DIGITS.' digit angka.');

                        return;
                    }

                    if (WhatsAppNumber::normalize($value) === null) {
                        $fail('Nomor WhatsApp harus nomor HP Indonesia berawalan 08, 62, atau +62 (contoh 0812 3456 7890). Nomor telepon tetap dan nomor luar negeri tidak diterima.');
                    }
                },
            ],
            'address' => ['nullable', 'string', 'max:500'],
            self::CONFIRM_FIELD => ['nullable', 'string', 'max:20'],
        ];
    }

    /**
     * Peringatan + konfirmasi wajib bila nomor sudah dipakai profil lain (H3, H3a).
     *
     * @return array<int, Closure(Validator): void>
     */
    public function after(): array
    {
        return [
            function (Validator $validator): void {
                if ($validator->errors()->isNotEmpty()) {
                    return;
                }

                $phone = $this->canonicalPhone();
                $current = $this->currentCustomer();

                // H3a: nomor tidak berubah saat edit → tanpa konfirmasi.
                if ($current !== null && $current->phone === $phone) {
                    return;
                }

                $isShared = app(CustomersByPhone::class)->isUsedByAnotherCustomer($phone, $current?->getKey());

                if ($isShared && $this->input(self::CONFIRM_FIELD) !== $phone) {
                    $validator->errors()->add(
                        self::CONFIRM_FIELD,
                        'Nomor ini sudah dipakai profil pelanggan lain. Pastikan ini orang yang berbeda, lalu centang konfirmasi untuk tetap menyimpan.',
                    );
                }
            },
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
            'phone' => $this->canonicalPhone(),
            'address' => $data['address'] ?? null,
        ];
    }

    /**
     * Hanya dipanggil setelah rule phone lulus, sehingga normalisasi pasti berhasil.
     */
    private function canonicalPhone(): string
    {
        return (string) WhatsAppNumber::normalize((string) $this->input('phone'));
    }

    private function currentCustomer(): ?Customer
    {
        $customer = $this->route('customer');

        return $customer instanceof Customer ? $customer : null;
    }
}
