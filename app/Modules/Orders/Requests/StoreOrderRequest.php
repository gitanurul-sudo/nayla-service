<?php

namespace App\Modules\Orders\Requests;

use App\Modules\Customers\Models\Customer;
use App\Modules\Customers\Queries\CustomersByPhone;
use App\Modules\Orders\Enums\DeviceAccessMethod;
use App\Modules\Orders\Enums\Priority;
use App\Modules\Orders\Enums\ServiceMode;
use App\Modules\Orders\Models\ServiceCategory;
use App\Modules\Orders\Queries\ActiveServiceCategories;
use App\Modules\Orders\Services\DeviceAccessVault;
use App\Support\WhatsApp\WhatsAppNumber;
use Closure;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\UploadedFile;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/**
 * Validasi penerimaan pesanan (spec 3.2 §2.1 langkah 2–6). Role dijaga
 * middleware role:admin; cabang dari sesi staf (branch_id bukan input).
 *
 * Profil: pilih `customer_id` ATAU isi profil baru (`new_customer_*`), tidak
 * keduanya (N1, AC-30). Profil baru dengan nomor yang sudah dipakai → wajib
 * konfirmasi H3 (nilai = nomor kanonik).
 *
 * Nilai rahasia akses (`device_access_secret`) tidak pernah di-flash ke session
 * (dontFlash) dan tidak muncul di pesan error.
 */
class StoreOrderRequest extends FormRequest
{
    public const CONFIRM_FIELD = 'confirm_shared_phone';

    public const SECRET_FIELD = 'device_access_secret';

    public const MAX_PHOTOS = 5;

    public const MAX_PHOTO_KB = 5120;

    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    protected function prepareForValidation(): void
    {
        $trim = fn (mixed $value) => is_string($value) ? (trim($value) === '' ? null : trim($value)) : $value;

        $fields = ['new_customer_name', 'new_customer_phone', 'alt_phone', 'alt_contact_name', 'service_mode', 'service_category_id', 'priority'];
        $this->merge(collect($fields)->mapWithKeys(fn ($field) => [$field => $trim($this->input($field))])->all());

        $this->normalizeSecret();
    }

    /**
     * Toleran format ketik: PIN "1234 5678" -> "12345678"; pola "1596" / "1 5 9 6" / "1-5-9-6" -> "1-5-9-6".
     * Password tidak diubah sama sekali.
     */
    private function normalizeSecret(): void
    {
        $secret = $this->input(self::SECRET_FIELD);
        if (! is_string($secret)) {
            return;
        }

        $normalized = match (DeviceAccessMethod::tryFrom((string) $this->input('device_access_method'))) {
            DeviceAccessMethod::Pin => preg_replace('/[\s\-.]+/', '', $secret),
            DeviceAccessMethod::Pola => preg_match('/^[\s\-.,>1-9]*$/', $secret) === 1
                ? implode('-', str_split(preg_replace('/\D+/', '', $secret)))
                : trim($secret),
            default => $secret,
        };

        $this->merge([self::SECRET_FIELD => $normalized]);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'submission_token' => ['required', 'uuid'],

            'customer_id' => ['nullable', 'integer', Rule::exists(Customer::class, 'id'), 'prohibits:new_customer_name,new_customer_phone'],
            'new_customer_name' => ['required_without:customer_id', 'nullable', 'string', 'min:2', 'max:100'],
            'new_customer_phone' => ['required_without:customer_id', 'nullable', 'string', 'max:20', $this->whatsAppRule()],
            self::CONFIRM_FIELD => ['nullable', 'string', 'max:20'],

            'device_brand' => ['required', 'string', 'max:100'],
            'device_model' => ['required', 'string', 'max:100'],
            // Wajib bila katalog punya kategori aktif; katalog kosong → boleh kosong (D12) agar form tidak macet.
            'service_category_id' => [
                Rule::requiredIf(fn () => app(ActiveServiceCategories::class)->all() !== []),
                'nullable', 'integer', Rule::exists(ServiceCategory::class, 'id')->where('is_active', true),
            ],
            'complaint' => ['required', 'string', 'max:2000'],
            'accessories' => ['required', 'string', 'max:1000'],
            'physical_condition' => ['required', 'string', 'max:1000'],
            'service_mode' => ['required', Rule::enum(ServiceMode::class)],
            'priority' => ['nullable', Rule::enum(Priority::class)],

            'alt_phone' => ['nullable', 'string', 'max:20', $this->whatsAppRule()],
            'alt_contact_name' => ['nullable', 'string', 'max:100'],

            // Slice 7B: pesanan klaim garansi tertaut nota asal (cabang ini, pelanggan sama, Selesai).
            'warranty_of_order_id' => ['nullable', 'integer', 'required_with:warranty_claim'],
            'warranty_claim' => ['nullable', 'array'],
            'warranty_claim.items' => ['required_with:warranty_of_order_id', 'array', 'min:1', 'max:50'],
            'warranty_claim.items.*' => ['integer'],
            'warranty_claim.exception_reason' => ['nullable', 'string', 'max:500'],

            'device_access_method' => ['required', Rule::enum(DeviceAccessMethod::class)],
            self::SECRET_FIELD => ['nullable', 'string', 'max:255'],

            // Opsional: saat toko ramai admin boleh lewati, foto bisa ditambah nanti di detail pesanan.
            'photos' => ['nullable', 'array', 'max:'.self::MAX_PHOTOS],
            // mimes memakai deteksi isi file di server, bukan ekstensi dari klien.
            'photos.*' => ['required', 'file', 'mimes:jpg,jpeg,png', 'max:'.self::MAX_PHOTO_KB],
        ];
    }

    /**
     * @return array<int, Closure(Validator): void>
     */
    public function after(): array
    {
        return [
            function (Validator $validator): void {
                $this->validateAltContactName($validator);
                $this->validateDeviceAccess($validator);

                if ($validator->errors()->isEmpty()) {
                    $this->validateSharedPhone($validator);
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
            'submission_token.*' => 'Form kedaluwarsa. Muat ulang halaman lalu isi kembali.',
            'customer_id.prohibits' => 'Pilih profil yang ada ATAU buat profil baru, tidak keduanya.',
            'customer_id.exists' => 'Profil pelanggan tidak ditemukan.',
            'new_customer_name.required_without' => 'Pilih profil pelanggan atau isi nama profil baru.',
            'new_customer_phone.required_without' => 'Nomor WhatsApp profil baru wajib diisi.',
            'service_category_id.required' => 'Pilih kategori layanan.',
            'service_category_id.exists' => 'Kategori layanan tidak ditemukan atau sudah nonaktif.',
            'complaint.required' => 'Keluhan wajib diisi.',
            'accessories.required' => 'Kelengkapan wajib diisi (tulis "tidak ada" bila kosong).',
            'physical_condition.required' => 'Kondisi fisik wajib diisi.',
            'device_brand.required' => 'Merek perangkat wajib diisi.',
            'device_model.required' => 'Model perangkat wajib diisi.',
            'service_mode.required' => 'Pilih mode layanan: Ditunggu atau Ditinggal.',
            'service_mode.enum' => 'Mode layanan harus Ditunggu atau Ditinggal.',
            'device_access_method.required' => 'Pilih cara akses perangkat.',
            'photos.max' => 'Foto penerimaan maksimal '.self::MAX_PHOTOS.'.',
            'photos.*.mimes' => 'Foto harus JPG, JPEG, atau PNG.',
            'photos.*.max' => 'Ukuran foto maksimal 5 MB.',
            'photos.*.file' => 'Foto gagal diunggah.',
        ];
    }

    /**
     * Data penerimaan untuk OrderIntakeService. Nomor sudah kanonik +62.
     *
     * @return array<string, mixed>
     */
    public function intakeData(): array
    {
        $data = $this->validated();
        $method = DeviceAccessMethod::from($data['device_access_method']);

        return [
            'submission_token' => strtolower($data['submission_token']),
            'customer_id' => isset($data['customer_id']) ? (int) $data['customer_id'] : null,
            'new_customer' => isset($data['customer_id']) ? null : [
                'name' => preg_replace('/\s+/', ' ', (string) $data['new_customer_name']),
                'phone' => (string) WhatsAppNumber::normalize((string) $data['new_customer_phone']),
            ],
            'order' => [
                'service_category_id' => $data['service_category_id'] ?? null,
                'device_brand' => trim($data['device_brand']),
                'device_model' => trim($data['device_model']),
                'complaint' => trim($data['complaint']),
                'accessories' => trim($data['accessories']),
                'physical_condition' => trim($data['physical_condition']),
                'service_mode' => $data['service_mode'],
                'alt_phone' => isset($data['alt_phone']) ? WhatsAppNumber::normalize($data['alt_phone']) : null,
                'alt_contact_name' => $data['alt_contact_name'] ?? null,
            ],
            'priority' => Priority::from($data['priority'] ?? Priority::Normal->value),
            'access_method' => $method,
            'access_secret' => $method->requiresSecret() ? (string) $this->input(self::SECRET_FIELD) : null,
            'warranty_of_order_id' => isset($data['warranty_of_order_id']) ? (int) $data['warranty_of_order_id'] : null,
            'warranty_claim' => $data['warranty_claim'] ?? [],
        ];
    }

    /**
     * @return list<UploadedFile>
     */
    public function photos(): array
    {
        return array_values($this->file('photos', []));
    }

    private function whatsAppRule(): Closure
    {
        return function (string $attribute, mixed $value, Closure $fail): void {
            if (is_string($value) && WhatsAppNumber::normalize($value) === null) {
                $fail(WhatsAppNumber::INVALID_MESSAGE);
            }
        };
    }

    /** G8: nama kontak alternatif hanya boleh bila nomor alternatif diisi. */
    private function validateAltContactName(Validator $validator): void
    {
        if ($this->filled('alt_contact_name') && ! $this->filled('alt_phone')) {
            $validator->errors()->add('alt_contact_name', 'Isi nomor alternatif terlebih dahulu.');
        }
    }

    /** G1a/TS-1: nilai rahasia wajib untuk pin/password/pola, dilarang untuk metode lain. */
    private function validateDeviceAccess(Validator $validator): void
    {
        $method = DeviceAccessMethod::tryFrom((string) $this->input('device_access_method'));
        $secret = $this->input(self::SECRET_FIELD);
        $secret = is_string($secret) && $secret !== '' ? $secret : null;

        if ($method === null) {
            return;
        }

        if (! $method->requiresSecret()) {
            if ($secret !== null) {
                $validator->errors()->add(self::SECRET_FIELD, 'Metode ini tidak memerlukan PIN, password, atau pola.');
            }

            return;
        }

        $message = match (true) {
            $secret === null => "{$method->label()} wajib diisi.",
            $method === DeviceAccessMethod::Pin && preg_match('/^\d{4,16}$/', $secret) !== 1 => 'PIN harus 4–16 digit angka.',
            $method === DeviceAccessMethod::Pola && ! DeviceAccessVault::isValidPattern($secret) => 'Pola harus 4–9 titik (angka 1–9), tidak boleh ada titik yang dipakai dua kali. Contoh: 1596 atau 1-5-9-6.',
            default => null,
        };

        if ($message !== null) {
            $validator->errors()->add(self::SECRET_FIELD, $message);
        }
    }

    /** H3: profil baru dengan nomor yang sudah dipakai profil lain → wajib konfirmasi. */
    private function validateSharedPhone(Validator $validator): void
    {
        if ($this->filled('customer_id')) {
            return;
        }

        $phone = (string) WhatsAppNumber::normalize((string) $this->input('new_customer_phone'));

        if (app(CustomersByPhone::class)->isUsedByAnotherCustomer($phone) && $this->input(self::CONFIRM_FIELD) !== $phone) {
            $validator->errors()->add(
                self::CONFIRM_FIELD,
                'Nomor ini sudah dipakai profil pelanggan lain. Pilih profil yang ada, atau centang konfirmasi bahwa ini orang yang berbeda.',
            );
        }
    }
}
