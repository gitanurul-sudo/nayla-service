<?php

namespace App\Modules\Consultations\Requests;

use App\Support\WhatsApp\WhatsAppNumber;
use Closure;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Validasi form konsultasi publik (SRS FR-PUB-02, §9.3).
 *
 * Nomor WhatsApp mengikuti G3 (sama dengan profil pelanggan): hanya nomor HP Indonesia
 * berawalan 08, 62, +62 yang diikuti angka 8; telepon tetap, nomor luar negeri, dan nomor
 * tanpa awalan ditolak. Validasi memakai App\Support\WhatsApp\WhatsAppNumber (satu aturan
 * bersama). Konsultasi belum disimpan; saat penyimpanan dibuat, simpan hasil
 * WhatsAppNumber::normalize() (+62) dan tampilkan dengan WhatsAppNumber::display() (08).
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
                'required', 'string', 'max:20',
                function (string $attribute, mixed $value, Closure $fail): void {
                    if (is_string($value) && WhatsAppNumber::normalize($value) === null) {
                        $fail(WhatsAppNumber::INVALID_MESSAGE);
                    }
                },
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

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'whatsapp.required' => 'Nomor WhatsApp wajib diisi.',
            'whatsapp.max' => 'Nomor WhatsApp maksimal 20 karakter.',
        ];
    }
}
