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
            'type' => ['required', Rule::enum(StockMovementType::class)->only(StockMovementType::manualCases())],
            'quantity' => ['required', 'integer', 'min:1', 'max:100000'],
            'reason' => ['nullable', 'string', 'max:500', Rule::requiredIf(fn () => StockMovementType::tryFrom((string) $this->input('type'))?->requiresReason() ?? false)],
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
            'reason.required' => 'Alasan wajib diisi.',
            'type.enum' => 'Jenis mutasi tidak valid. Stok pembelian dicatat lewat menu Pembelian.',
        ];
    }

    public function movementType(): StockMovementType
    {
        return StockMovementType::from($this->validated('type'));
    }
}
