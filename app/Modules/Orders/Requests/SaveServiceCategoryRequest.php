<?php

namespace App\Modules\Orders\Requests;

use App\Modules\Orders\Models\ServiceCategory;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Validasi tambah/edit kategori layanan. Otorisasi role ditegakkan middleware
 * role:admin pada grup route Admin (routes/web/admin.php).
 *
 * Nama unik terhadap SEMUA kategori, termasuk yang nonaktif (kategori nonaktif
 * diaktifkan kembali, bukan dibuat ulang).
 */
class SaveServiceCategoryRequest extends FormRequest
{
    /** Dipakai rule unique dan penanganan konflik UNIQUE di database (race condition). */
    public const DUPLICATE_NAME_MESSAGE = 'Nama kategori sudah dipakai (termasuk kategori nonaktif). Aktifkan kembali kategori tersebut bila diperlukan.';

    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    protected function prepareForValidation(): void
    {
        $name = $this->input('name');

        $this->merge([
            // Hanya string yang dirapikan; tipe lain dibiarkan agar ditolak rule 'string'.
            'name' => is_string($name) ? preg_replace('/\s+/', ' ', trim($name)) : $name,
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $current = $this->route('serviceCategory');

        return [
            'name' => [
                'required', 'string', 'max:100',
                Rule::unique('service_categories', 'name')
                    ->ignore($current instanceof ServiceCategory ? $current->getKey() : null),
            ],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'name.required' => 'Nama kategori wajib diisi.',
            'name.string' => 'Nama kategori tidak valid.',
            'name.max' => 'Nama kategori maksimal 100 karakter.',
            'name.unique' => self::DUPLICATE_NAME_MESSAGE,
        ];
    }

    /**
     * @return array{name: string}
     */
    public function categoryData(): array
    {
        return ['name' => $this->validated('name')];
    }
}
