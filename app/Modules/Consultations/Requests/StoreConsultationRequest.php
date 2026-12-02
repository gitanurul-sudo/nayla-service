<?php

namespace App\Modules\Consultations\Requests;

use App\Support\Branches\PublicBranchContext;
use App\Support\WhatsApp\WhatsAppNumber;
use Closure;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Validasi form konsultasi publik (SRS FR-PUB-02, §9.3).
 *
 * Nomor WhatsApp mengikuti G3 (sama dengan profil pelanggan): hanya nomor HP Indonesia
 * berawalan 08, 62, +62 yang diikuti angka 8; telepon tetap, nomor luar negeri, dan nomor
 * tanpa awalan ditolak. Validasi memakai App\Support\WhatsApp\WhatsAppNumber (satu aturan
 * bersama). Disimpan kanonik lewat WhatsAppNumber::normalize() (+62), tampil 08 (Slice 2).
 *
 * Honeypot `website` (§9.3): field tersembunyi; manusia membiarkannya kosong.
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
        // OD-04 (keputusan 1a): toko wajib dipilih bila cabang aktif > 1; hanya kode cabang aktif.
        $codes = app(PublicBranchContext::class)->activeBranches()->pluck('code')->all();

        return [
            'cabang' => [count($codes) > 1 ? 'required' : 'nullable', 'string', Rule::in($codes)],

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

            // Honeypot: tidak divalidasi ketat agar bot tidak mendapat petunjuk.
            'website' => ['nullable', 'string', 'max:255'],
        ];
    }

    /** Honeypot terisi = kiriman otomatis (§9.3). */
    public function isBot(): bool
    {
        return trim((string) $this->input('website')) !== '';
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'whatsapp.required' => 'Nomor WhatsApp wajib diisi.',
            'whatsapp.max' => 'Nomor WhatsApp maksimal 20 karakter.',
            'cabang.required' => 'Pilih toko Nayla Service yang ingin kamu hubungi.',
            'cabang.in' => 'Toko yang dipilih tidak tersedia.',
        ];
    }
}
