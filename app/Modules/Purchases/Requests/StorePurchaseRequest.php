<?php

namespace App\Modules\Purchases\Requests;

use App\Modules\Purchases\Models\Purchase;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Form pembelian banyak baris (§14.4.3). Baris kosong diabaikan; harga boleh "Rp 85.000".
 * Sparepart tidak boleh dobel dalam satu pembelian (gabungkan jumlahnya).
 */
class StorePurchaseRequest extends FormRequest
{
    public const MAX_ITEMS = 50;

    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    protected function prepareForValidation(): void
    {
        $items = [];
        foreach ((array) $this->input('items', []) as $row) {
            if (! is_array($row) || (blank($row['spare_part_id'] ?? null) && blank($row['quantity'] ?? null) && blank($row['unit_cost'] ?? null))) {
                continue;
            }

            $cost = $row['unit_cost'] ?? null;
            if (is_string($cost)) {
                $digits = preg_replace('/\D+/', '', $cost);
                $cost = $digits === '' ? null : $digits;
            }

            $items[] = ['spare_part_id' => $row['spare_part_id'] ?? null, 'quantity' => $row['quantity'] ?? null, 'unit_cost' => $cost];
        }

        $trim = fn (mixed $value) => is_string($value) ? (trim($value) ?: null) : $value;

        $this->merge([
            'items' => $items,
            'supplier_invoice' => $trim($this->input('supplier_invoice')),
            'order_number' => $trim($this->input('order_number')),
            'note' => $trim($this->input('note')),
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'supplier_id' => ['nullable', 'integer'],
            'supplier_invoice' => ['nullable', 'string', 'max:100'],
            'order_number' => ['nullable', 'string', 'max:30'],
            'purchased_on' => ['required', 'date_format:Y-m-d', 'before_or_equal:'.CarbonImmutable::now(config('orders.number_timezone'))->toDateString(), 'after:2000-01-01'],
            'note' => ['nullable', 'string', 'max:'.Purchase::NOTE_MAX],
            'items' => ['required', 'array', 'min:1', 'max:'.self::MAX_ITEMS],
            'items.*.spare_part_id' => ['required', 'integer', 'distinct'],
            'items.*.quantity' => ['required', 'integer', 'min:1', 'max:100000'],
            'items.*.unit_cost' => ['required', 'integer', 'min:0', 'max:1000000000'],
            'submission_token' => ['required', 'uuid'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'items.required' => 'Isi minimal satu sparepart.',
            'items.min' => 'Isi minimal satu sparepart.',
            'items.*.spare_part_id.required' => 'Pilih sparepart di setiap baris.',
            'items.*.spare_part_id.distinct' => 'Sparepart yang sama muncul dua kali. Gabungkan jumlahnya di satu baris.',
            'items.*.quantity.required' => 'Jumlah wajib diisi di setiap baris.',
            'items.*.quantity.min' => 'Jumlah minimal 1.',
            'items.*.unit_cost.required' => 'Harga beli satuan wajib diisi di setiap baris.',
            'purchased_on.before_or_equal' => 'Tanggal pembelian tidak boleh di masa depan.',
        ];
    }

    public function purchasedOn(): CarbonImmutable
    {
        return CarbonImmutable::createFromFormat('Y-m-d', $this->validated('purchased_on'))->startOfDay();
    }

    /**
     * @return list<array{spare_part_id: int, quantity: int, unit_cost: int}>
     */
    public function items(): array
    {
        return array_map(fn (array $row) => [
            'spare_part_id' => (int) $row['spare_part_id'],
            'quantity' => (int) $row['quantity'],
            'unit_cost' => (int) $row['unit_cost'],
        ], $this->validated('items'));
    }
}
