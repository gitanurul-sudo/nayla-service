<?php

namespace App\Modules\Orders\Requests;

use App\Modules\Orders\Enums\ServiceMode;
use App\Modules\Orders\Models\ServiceCategory;
use App\Modules\Orders\Services\OrderCorrectionService;
use App\Support\WhatsApp\WhatsAppNumber;
use Closure;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/**
 * Koreksi data penerimaan (G12, G12a; AC-47). Alasan wajib. Hanya field G12a
 * yang diterima; field lain (nomor nota, cabang, status, prioritas, pelanggan,
 * nilai akses) diabaikan karena tidak ada di rules.
 */
class CorrectOrderRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    protected function prepareForValidation(): void
    {
        $trim = fn (mixed $value) => is_string($value) ? (trim($value) === '' ? null : trim($value)) : $value;

        $this->merge(collect([...OrderCorrectionService::FIELDS, 'reason'])
            ->mapWithKeys(fn ($field) => [$field => $trim($this->input($field))])
            ->all());
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $order = $this->route('order');

        return [
            'reason' => ['required', 'string', 'min:5', 'max:1000'],
            'device_brand' => ['required', 'string', 'max:100'],
            'device_model' => ['required', 'string', 'max:100'],
            'complaint' => ['required', 'string', 'max:2000'],
            'accessories' => ['required', 'string', 'max:1000'],
            'physical_condition' => ['required', 'string', 'max:1000'],
            // Kategori aktif, ATAU kategori lama pesanan ini walau sudah nonaktif (AC-20).
            'service_category_id' => ['nullable', 'integer', Rule::exists(ServiceCategory::class, 'id')->where(
                fn ($query) => $query->where('is_active', true)->orWhere('id', $order?->service_category_id)
            )],
            'service_mode' => ['required', Rule::enum(ServiceMode::class)],
            'alt_phone' => ['nullable', 'string', 'max:20', function (string $attribute, mixed $value, Closure $fail) {
                if (is_string($value) && WhatsAppNumber::normalize($value) === null) {
                    $fail(WhatsAppNumber::INVALID_MESSAGE);
                }
            }],
            'alt_contact_name' => ['nullable', 'string', 'max:100'],
        ];
    }

    /**
     * @return array<int, Closure(Validator): void>
     */
    public function after(): array
    {
        return [function (Validator $validator): void {
            if ($this->filled('alt_contact_name') && ! $this->filled('alt_phone')) {
                $validator->errors()->add('alt_contact_name', 'Isi nomor alternatif terlebih dahulu.');
            }
        }];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'reason.required' => 'Alasan koreksi wajib diisi.',
            'reason.min' => 'Alasan koreksi minimal 5 karakter.',
            'service_category_id.exists' => 'Kategori layanan tidak ditemukan atau sudah nonaktif.',
            'service_mode.required' => 'Pilih mode layanan: Ditunggu atau Ditinggal.',
            'service_mode.enum' => 'Mode layanan harus Ditunggu atau Ditinggal.',
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function correctedValues(): array
    {
        $data = $this->safe()->only(OrderCorrectionService::FIELDS);
        $data['alt_phone'] = isset($data['alt_phone']) ? WhatsAppNumber::normalize($data['alt_phone']) : null;

        return $data + array_fill_keys(OrderCorrectionService::FIELDS, null);
    }
}
