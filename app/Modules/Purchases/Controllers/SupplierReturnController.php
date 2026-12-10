<?php

namespace App\Modules\Purchases\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Inventory\Models\SparePart;
use App\Modules\Purchases\Enums\ReturnResult;
use App\Modules\Purchases\Enums\ReturnSource;
use App\Modules\Purchases\Models\Supplier;
use App\Modules\Purchases\Models\SupplierReturn;
use App\Modules\Purchases\Services\SupplierReturnService;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

/** Retur ke supplier cabang login (§16.9; Slice 7A). Khusus Admin (role:admin). */
class SupplierReturnController extends Controller
{
    public const MAX_ITEMS = 30;

    public function index(Request $request): View
    {
        $open = $request->query('status') !== 'semua';

        $returns = SupplierReturn::query()
            ->with(['supplier:id,name', 'sparePart:id,name,sku', 'creator:id,name'])
            ->withSum('outcomes', 'quantity')
            ->when($open, fn ($query) => $query->whereRaw(
                'quantity > (select coalesce(sum(o.quantity), 0) from supplier_return_outcomes o where o.supplier_return_id = supplier_returns.id)'
            ))
            ->orderByDesc('sent_on')->orderByDesc('id')
            ->paginate(20)
            ->withQueryString();

        return view('admin.retur-supplier.index', [
            'returns' => $returns,
            'open' => $open,
            'suppliers' => Supplier::query()->active()->orderBy('name')->get(['id', 'name']),
            // Hanya barang yang punya stok (tersedia/rusak) di cabang ini — daftar pendek, bukan 2.000+.
            'parts' => SparePart::query()
                ->with('branchBalance:id,spare_part_id,available,damaged')
                ->where(fn ($query) => $query
                    ->whereHas('branchBalance', fn ($q) => $q->where('available', '>', 0)->orWhere('damaged', '>', 0))
                    ->orWhere('spare_parts.id', (int) $request->query('sparepart', 0)))
                ->orderBy('name')->get(['id', 'name', 'sku']),
            'preselect' => (int) $request->query('sparepart', 0) ?: null,
            'maxItems' => self::MAX_ITEMS,
            'sources' => ReturnSource::cases(),
            'token' => (string) Str::uuid(),
            'today' => self::today(),
        ]);
    }

    public function store(Request $request, SupplierReturnService $service): RedirectResponse
    {
        if ($request->has('items')) {
            return $this->storeMany($request, $service);
        }

        $data = $request->validate([
            'supplier_id' => ['required', 'integer'],
            'spare_part_id' => ['required', 'integer'],
            'source' => ['required', Rule::enum(ReturnSource::class)],
            'quantity' => ['required', 'integer', 'min:1', 'max:100000'],
            'reason' => ['required', 'string', 'max:'.SupplierReturn::REASON_MAX],
            'sent_on' => ['required', 'date_format:Y-m-d'],
            'submission_token' => ['required', 'uuid'],
        ], ['reason.required' => 'Alasan retur wajib diisi.']);

        $return = $service->send(
            (int) $data['supplier_id'], (int) $data['spare_part_id'], ReturnSource::from($data['source']),
            (int) $data['quantity'], $data['reason'], CarbonImmutable::createFromFormat('Y-m-d', $data['sent_on']),
            $request->user(), $data['submission_token'],
        );

        return $this->toWorkspace('retur-supplier.show', $return)
            ->with('status', 'Retur tercatat. Barang keluar dari '.mb_strtolower($return->source->label()).' sambil menunggu jawaban supplier.');
    }

    /** Form banyak baris (CR-UJI-13): tiap baris punya supplier sendiri. */
    private function storeMany(Request $request, SupplierReturnService $service): RedirectResponse
    {
        $rows = array_values(array_filter((array) $request->input('items', []), fn ($row) => is_array($row) && filled($row['spare_part_id'] ?? null)));
        $request->merge(['items' => $rows]);

        $data = $request->validate([
            'items' => ['required', 'array', 'min:1', 'max:'.self::MAX_ITEMS],
            'items.*.supplier_id' => ['required', 'integer'],
            'items.*.spare_part_id' => ['required', 'integer'],
            'items.*.source' => ['required', Rule::enum(ReturnSource::class)],
            'items.*.quantity' => ['required', 'integer', 'min:1', 'max:100000'],
            'items.*.reason' => ['required', 'string', 'max:'.SupplierReturn::REASON_MAX],
            'sent_on' => ['required', 'date_format:Y-m-d'],
            'submission_token' => ['required', 'uuid'],
        ], [
            'items.required' => 'Tambahkan minimal satu barang.',
            'items.*.supplier_id.required' => 'Pilih supplier di setiap baris.',
            'items.*.reason.required' => 'Alasan retur wajib diisi di setiap baris.',
            'items.*.quantity.min' => 'Jumlah minimal 1.',
        ]);

        $returns = $service->sendMany(array_map(fn (array $row) => [
            'supplier_id' => (int) $row['supplier_id'],
            'spare_part_id' => (int) $row['spare_part_id'],
            'source' => ReturnSource::from($row['source']),
            'quantity' => (int) $row['quantity'],
            'reason' => (string) $row['reason'],
        ], $data['items']), CarbonImmutable::createFromFormat('Y-m-d', $data['sent_on']), $request->user(), $data['submission_token']);

        if (count($returns) === 1) {
            return $this->toWorkspace('retur-supplier.show', $returns[0])
                ->with('status', 'Retur tercatat. Barang keluar dari stok sambil menunggu jawaban supplier.');
        }

        $suppliers = collect($returns)->pluck('supplier_id')->unique()->count();

        return $this->toWorkspace('retur-supplier')
            ->with('status', count($returns).' barang retur tercatat'.($suppliers > 1 ? " ke {$suppliers} supplier" : '').'. Barang keluar dari stok sambil menunggu jawaban supplier.');
    }

    public function show(SupplierReturn $supplierReturn): View
    {
        $supplierReturn->load(['supplier:id,name', 'sparePart:id,name,sku', 'creator:id,name', 'outcomes' => fn ($q) => $q->orderBy('id'), 'outcomes.creator:id,name']);

        return view('admin.retur-supplier.show', [
            'return' => $supplierReturn,
            'pending' => $supplierReturn->pendingQuantity(),
            'results' => ReturnResult::cases(),
            'token' => (string) Str::uuid(),
            'today' => self::today(),
        ]);
    }

    public function resolve(Request $request, SupplierReturn $supplierReturn, SupplierReturnService $service): RedirectResponse
    {
        $request->merge(['amount' => ($amount = preg_replace('/\D+/', '', (string) $request->input('amount'))) === '' ? null : $amount]);
        $result = ReturnResult::tryFrom((string) $request->input('result'));

        $data = $request->validate([
            'result' => ['required', Rule::enum(ReturnResult::class)],
            'quantity' => ['required', 'integer', 'min:1', 'max:100000'],
            'amount' => [$result?->hasAmount() ? 'required' : 'nullable', 'integer', 'min:0', 'max:1000000000'],
            'note' => [$result === ReturnResult::Ditolak ? 'required' : 'nullable', 'string', 'max:500'],
            'resolved_on' => ['required', 'date_format:Y-m-d'],
            'submission_token' => ['required', 'uuid'],
        ], ['amount.required' => 'Nominal wajib diisi.', 'note.required' => 'Alasan penolakan supplier wajib diisi.']);

        $outcome = $service->resolve(
            $supplierReturn, ReturnResult::from($data['result']), (int) $data['quantity'],
            isset($data['amount']) ? (int) $data['amount'] : null, $data['note'] ?? null,
            CarbonImmutable::createFromFormat('Y-m-d', $data['resolved_on']), $request->user(), $data['submission_token'],
        );

        return $this->toWorkspace('retur-supplier.show', $supplierReturn)
            ->with('status', 'Hasil retur tercatat: '.$outcome->result->label().' '.$outcome->quantity.' pcs.');
    }

    private static function today(): string
    {
        return CarbonImmutable::now(config('orders.number_timezone'))->toDateString();
    }
}
