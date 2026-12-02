<?php

namespace App\Modules\Purchases\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Inventory\Models\SparePart;
use App\Modules\Purchases\Models\Purchase;
use App\Modules\Purchases\Models\Supplier;
use App\Modules\Purchases\Requests\StorePurchaseRequest;
use App\Modules\Purchases\Services\PurchaseService;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

/**
 * Pembelian sparepart cabang login (§14.4.3; FR-ADM-INV-03/09). Khusus Admin (role:admin):
 * Teknisi tidak melihat harga modal & riwayat pembelian (§14.4.9, AT-31).
 */
class PurchaseController extends Controller
{
    public function index(Request $request): View
    {
        $supplierId = (int) $request->query('supplier', 0) ?: null;
        $from = self::date($request->query('dari'));
        $until = self::date($request->query('sampai'));

        $purchases = Purchase::query()
            ->with(['supplier:id,name', 'creator:id,name'])
            ->withCount('items')
            ->when($supplierId, fn ($query) => $query->where('supplier_id', $supplierId))
            ->when($from, fn ($query) => $query->whereDate('purchased_on', '>=', $from))
            ->when($until, fn ($query) => $query->whereDate('purchased_on', '<=', $until))
            ->orderByDesc('purchased_on')->orderByDesc('id')
            ->paginate(20)
            ->withQueryString();

        return view('admin.pembelian.index', [
            'purchases' => $purchases,
            'suppliers' => Supplier::query()->orderBy('name')->get(['id', 'name']),
            'supplierId' => $supplierId,
            'from' => $from,
            'until' => $until,
        ]);
    }

    public function create(): View
    {
        return view('admin.pembelian.create', [
            'suppliers' => Supplier::query()->active()->orderBy('name')->get(['id', 'name']),
            'parts' => SparePart::query()->active()
                ->with(['category:id,name', 'branchBalance:id,spare_part_id,available,last_cost'])
                ->orderBy('name')
                ->get(['id', 'spare_part_category_id', 'name', 'sku']),
            'token' => (string) Str::uuid(),
            'today' => CarbonImmutable::now(config('orders.number_timezone'))->toDateString(),
            'maxItems' => StorePurchaseRequest::MAX_ITEMS,
            'orderNumber' => mb_substr(trim((string) request()->query('nota', '')), 0, 30),
        ]);
    }

    public function store(StorePurchaseRequest $request, PurchaseService $purchases): RedirectResponse
    {
        $purchase = $purchases->record(
            $request->validated('supplier_id') !== null ? (int) $request->validated('supplier_id') : null,
            $request->validated('order_number'),
            $request->validated('supplier_invoice'),
            $request->purchasedOn(),
            $request->items(),
            $request->validated('note'),
            $request->user(),
            $request->validated('submission_token'),
        );

        return redirect()->route('admin.pembelian.show', $purchase)
            ->with('status', 'Pembelian tercatat. Stok cabang ini bertambah dan harga modal diperbarui.');
    }

    public function show(Purchase $purchase): View
    {
        $purchase->load(['supplier', 'order:id,order_number', 'creator:id,name', 'items.sparePart:id,name,sku']);

        return view('admin.pembelian.show', ['purchase' => $purchase]);
    }

    private static function date(mixed $value): ?string
    {
        return is_string($value) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $value) === 1 && strtotime($value) !== false ? $value : null;
    }
}
