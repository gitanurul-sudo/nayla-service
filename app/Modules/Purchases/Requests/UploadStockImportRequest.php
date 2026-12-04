<?php

namespace App\Modules\Purchases\Requests;

use App\Modules\Purchases\Imports\StockImportPlan;
use App\Modules\Purchases\Models\Purchase;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** Unggah file import stok (Slice 13B). Role dicek middleware grup (Admin / Owner per toko). */
class UploadStockImportRequest extends FormRequest
{
    public const MAX_KB = 2048;

    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $purchase = Rule::requiredIf(fn () => $this->input('mode') === StockImportPlan::MODE_PURCHASE);

        return [
            'mode' => ['required', Rule::in([StockImportPlan::MODE_INITIAL, StockImportPlan::MODE_PURCHASE])],
            'file' => ['required', 'file', 'max:'.self::MAX_KB, 'extensions:xlsx,csv'],
            'purchased_on' => [$purchase, 'nullable', 'date_format:Y-m-d', 'before_or_equal:'.CarbonImmutable::now(config('orders.number_timezone'))->toDateString(), 'after:2000-01-01'],
            'supplier_id' => ['nullable', 'integer', Rule::exists('suppliers', 'id')->where('is_active', true)],
            'supplier_invoice' => ['nullable', 'string', 'max:100'],
            'note' => ['nullable', 'string', 'max:'.Purchase::NOTE_MAX],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'file.required' => 'Pilih file .xlsx atau .csv.',
            'file.max' => 'File maksimal 2 MB.',
            'file.extensions' => 'File harus .xlsx atau .csv.',
            'purchased_on.required' => 'Tanggal barang datang wajib diisi.',
            'purchased_on.before_or_equal' => 'Tanggal tidak boleh di masa depan.',
            'supplier_id.exists' => 'Supplier tidak aktif atau tidak ditemukan.',
        ];
    }

    /** @return array{purchased_on: ?string, supplier_id: ?int, supplier_invoice: ?string, note: ?string} */
    public function meta(): array
    {
        $purchase = $this->validated('mode') === StockImportPlan::MODE_PURCHASE;
        $clean = fn (?string $v) => $v === null || trim($v) === '' ? null : trim($v);

        return [
            'purchased_on' => $purchase ? $this->validated('purchased_on') : null,
            'supplier_id' => $purchase && $this->validated('supplier_id') ? (int) $this->validated('supplier_id') : null,
            'supplier_invoice' => $purchase ? $clean($this->validated('supplier_invoice')) : null,
            'note' => $purchase ? $clean($this->validated('note')) : null,
        ];
    }
}
