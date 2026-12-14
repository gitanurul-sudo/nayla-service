<?php

namespace App\Modules\Purchases\Requests;

use App\Modules\Purchases\Models\Purchase;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

/**
 * Stok masuk Owner yang dibagi ke toko (CR-UJI-32): tiap baris = barang datang + jumlah per toko.
 * Jumlah per toko wajib habis dibagi (total toko = jumlah datang), dicek juga di browser.
 */
class StoreSplitStockInRequest extends FormRequest
{
    public const MAX_ITEMS = StorePurchaseRequest::MAX_ITEMS;

    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    protected function prepareForValidation(): void
    {
        $items = [];
        foreach ((array) $this->input('items', []) as $row) {
            if (! is_array($row) || blank($row['spare_part_id'] ?? null)) {
                continue;
            }
            $cost = $row['unit_cost'] ?? null;
            if (is_string($cost)) {
                $digits = preg_replace('/\D+/', '', $cost);
                $cost = $digits === '' ? null : $digits;
            }
            $split = [];
            foreach ((array) ($row['split'] ?? []) as $branchId => $quantity) {
                if (! blank($quantity) && (int) $quantity > 0) {
                    $split[$branchId] = $quantity;
                }
            }
            $items[] = ['spare_part_id' => $row['spare_part_id'], 'quantity' => $row['quantity'] ?? null, 'unit_cost' => $cost, 'split' => $split];
        }

        $trim = fn (mixed $value) => is_string($value) ? (trim($value) ?: null) : $value;
        $this->merge(['items' => $items, 'supplier_invoice' => $trim($this->input('supplier_invoice')), 'note' => $trim($this->input('note'))]);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'supplier_id' => ['nullable', 'integer'],
            'supplier_invoice' => ['nullable', 'string', 'max:100'],
            'purchased_on' => ['required', 'date_format:Y-m-d', 'before_or_equal:'.CarbonImmutable::now(config('orders.number_timezone'))->toDateString(), 'after:2000-01-01'],
            'note' => ['nullable', 'string', 'max:'.Purchase::NOTE_MAX],
            'items' => ['required', 'array', 'min:1', 'max:'.self::MAX_ITEMS],
            'items.*.spare_part_id' => ['required', 'integer', 'distinct'],
            'items.*.quantity' => ['required', 'integer', 'min:1', 'max:100000'],
            'items.*.unit_cost' => ['required', 'integer', 'min:0', 'max:1000000000'],
            'items.*.split' => ['array'],
            'items.*.split.*' => ['integer', 'min:0', 'max:100000'],
            'submission_token' => ['required', 'uuid'],
        ];
    }

    /** Sisa yang belum dibagi = ditolak (keputusan Owner 14 Des 2026). */
    public function after(): array
    {
        return [function (Validator $validator) {
            if ($validator->errors()->isNotEmpty()) {
                return;
            }
            foreach ($this->input('items', []) as $i => $item) {
                $left = (int) $item['quantity'] - array_sum(array_map('intval', $item['split']));
                if ($left !== 0) {
                    $validator->errors()->add("items.$i.split", $left > 0
                        ? 'Masih ada barang yang belum dibagi ke toko (sisa '.$left.').'
                        : 'Jumlah yang dibagi lebih banyak dari barang yang datang.');
                }
            }
        }];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'items.required' => 'Isi minimal satu sparepart.',
            'items.min' => 'Isi minimal satu sparepart.',
            'items.*.spare_part_id.distinct' => 'Sparepart yang sama muncul dua kali. Gabungkan jumlahnya di satu baris.',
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
     * @return list<array{spare_part_id: int, unit_cost: int, split: array<int, int>}>
     */
    public function items(): array
    {
        return array_map(fn (array $row) => [
            'spare_part_id' => (int) $row['spare_part_id'],
            'unit_cost' => (int) $row['unit_cost'],
            'split' => array_map('intval', array_combine(array_map('intval', array_keys($row['split'])), $row['split'])),
        ], $this->validated('items'));
    }
}
