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
            'parts' => SparePart::query()
                ->with('branchBalance:id,spare_part_id,available,damaged')
                ->orderBy('name')->get(['id', 'name', 'sku']),
            'sources' => ReturnSource::cases(),
            'token' => (string) Str::uuid(),
            'today' => self::today(),
        ]);
    }

    public function store(Request $request, SupplierReturnService $service): RedirectResponse
    {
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

        return redirect()->route('admin.retur-supplier.show', $return)
            ->with('status', 'Retur tercatat. Barang keluar dari '.mb_strtolower($return->source->label()).' sambil menunggu jawaban supplier.');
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

        return redirect()->route('admin.retur-supplier.show', $supplierReturn)
            ->with('status', 'Hasil retur tercatat: '.$outcome->result->label().' '.$outcome->quantity.' pcs.');
    }

    private static function today(): string
    {
        return CarbonImmutable::now(config('orders.number_timezone'))->toDateString();
    }
}
