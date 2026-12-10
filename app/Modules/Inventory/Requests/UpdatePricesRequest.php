<?php

namespace App\Modules\Inventory\Requests;

use Illuminate\Foundation\Http\FormRequest;

/** Ubah harga cepat dari baris katalog (CR-UJI-9). Role dijaga middleware Admin/Owner. */
class UpdatePricesRequest extends FormRequest
{
    use NormalizesPrices;

    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    protected function prepareForValidation(): void
    {
        $this->normalizePrices();
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return $this->priceRules();
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return $this->priceMessages();
    }
}
