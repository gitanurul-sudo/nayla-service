<?php

namespace App\Modules\Orders\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\UploadedFile;

/** Foto tambahan (G14a, O5): 1–5 per unggahan, JPG/PNG (deteksi isi), ≤ 5 MB. */
class AddOrderPhotosRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'photos' => ['required', 'array', 'min:1', 'max:'.StoreOrderRequest::MAX_PHOTOS],
            'photos.*' => ['required', 'file', 'mimes:jpg,jpeg,png', 'max:'.StoreOrderRequest::MAX_PHOTO_KB],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'photos.required' => 'Pilih minimal 1 foto.',
            'photos.min' => 'Pilih minimal 1 foto.',
            'photos.max' => 'Maksimal '.StoreOrderRequest::MAX_PHOTOS.' foto per unggahan.',
            'photos.*.mimes' => 'Foto harus JPG, JPEG, atau PNG.',
            'photos.*.max' => 'Ukuran foto maksimal 5 MB.',
            'photos.*.file' => 'Foto gagal diunggah.',
        ];
    }

    /**
     * @return list<UploadedFile>
     */
    public function photos(): array
    {
        return array_values($this->file('photos', []));
    }
}
