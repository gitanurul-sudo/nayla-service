<?php

namespace App\Modules\Inventory\Requests;

use App\Modules\Inventory\Enums\StockMovementType;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** Stok awal / penyesuaian (FR-ADM-INV-02/03, §14.4.5). Alasan wajib untuk penyesuaian. */
class StoreStockMovementRequest extends FormRequest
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
            'type' => ['required', Rule::enum(StockMovementType::class)],
            'quantity' => ['required', 'integer', 'min:1', 'max:100000'],
            'reason' => ['nullable', 'string', 'max:500', Rule::requiredIf(fn () => $this->input('type') !== StockMovementType::StokAwal->value)],
            'submission_token' => ['required', 'uuid'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'quantity.min' => 'Jumlah minimal 1.',
            'reason.required' => 'Alasan penyesuaian wajib diisi.',
        ];
    }

    public function movementType(): StockMovementType
    {
        return StockMovementType::from($this->validated('type'));
    }
}
