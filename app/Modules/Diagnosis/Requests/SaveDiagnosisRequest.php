<?php

namespace App\Modules\Diagnosis\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Isi diagnosis (draft / kirim / koreksi). Field boleh kosong saat draft; kelengkapan
 * untuk Kirim dicek DiagnosisWorkflow (keputusan 6a). Sparepart: katalog ATAU nama manual.
 */
class SaveDiagnosisRequest extends FormRequest
{
    public const MAX_PARTS = 20;

    public const MAX_ESTIMATE = 100_000_000;

    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    protected function prepareForValidation(): void
    {
        $total = $this->input('estimated_total');

        if (is_string($total)) {
            // Terima "350.000" / "Rp 350.000" -> 350000.
            $digits = preg_replace('/\D+/', '', $total);
            $this->merge(['estimated_total' => $digits === '' ? null : $digits]);
        }
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'lock_version' => ['required', 'integer', 'min:0'],
            'findings' => ['nullable', 'string', 'max:5000'],
            'recommendation' => ['nullable', 'string', 'max:5000'],
            'estimated_total' => ['nullable', 'integer', 'min:0', 'max:'.self::MAX_ESTIMATE],
            'estimated_duration' => ['nullable', 'string', 'max:100'],
            'parts' => ['nullable', 'array', 'max:'.self::MAX_PARTS],
            'parts.*.spare_part_id' => ['nullable', 'integer', Rule::exists('spare_parts', 'id')],
            'parts.*.manual_name' => ['nullable', 'string', 'max:150'],
            'parts.*.quantity' => ['nullable', 'integer', 'min:1', 'max:99'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'estimated_total.integer' => 'Estimasi biaya harus angka Rupiah.',
            'estimated_total.max' => 'Estimasi biaya terlalu besar.',
            'parts.max' => 'Maksimal '.self::MAX_PARTS.' baris sparepart.',
            'parts.*.spare_part_id.exists' => 'Sparepart tidak ditemukan di katalog.',
            'parts.*.quantity.min' => 'Jumlah sparepart minimal 1.',
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function diagnosisData(): array
    {
        return [
            'findings' => $this->validated('findings'),
            'recommendation' => $this->validated('recommendation'),
            'estimated_total' => $this->validated('estimated_total'),
            'estimated_duration' => $this->validated('estimated_duration'),
            'parts' => array_values((array) $this->validated('parts', [])),
        ];
    }

    public function lockVersion(): int
    {
        return (int) $this->validated('lock_version');
    }
}
