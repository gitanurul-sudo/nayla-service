<?php

namespace App\Modules\Consultations\Requests;

use Illuminate\Foundation\Http\FormRequest;

/**
 * Validasi form konsultasi publik (SRS FR-PUB-02, §9.3).
 * Aturan dipindahkan apa adanya dari closure lama di routes/web.php.
 */
class StoreConsultationRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'nama' => ['required', 'string', 'max:100'],

            'whatsapp' => [
                'required',
                'regex:/^(?:\+62|62|0)[0-9]{9,13}$/',
            ],

            'model_hp' => ['required', 'string', 'max:100'],

            'keluhan' => ['required', 'string', 'max:500'],

            'foto' => [
                'nullable',
                'file',
                'mimes:jpg,jpeg,png',
                'max:5120',
            ],

            'persetujuan' => ['accepted'],
        ];
    }
}
