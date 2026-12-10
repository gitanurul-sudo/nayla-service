<?php

namespace App\Modules\Purchases\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Inventory\Models\SparePart;
use App\Modules\Inventory\Queries\SparePartList;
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

    public function create(SparePartList $list): View
    {
        return view('admin.pembelian.create', [
            'suppliers' => Supplier::query()->active()->orderBy('name')->get(['id', 'name']),
            // Daftar untuk kotak cari (dirender di browser): stok cabang ini + harga beli terakhir/modal katalog.
            'parts' => SparePart::query()->active()
                ->with(['branchBalance:id,spare_part_id,available,last_cost', 'deviceModels:id,brand,name'])
                ->orderBy('name')
                ->get(['id', 'spare_part_category_id', 'name', 'variant', 'sku', 'cost_price'])
                ->map(fn (SparePart $part) => [
                    'id' => $part->id,
                    'name' => $part->name,
                    'base' => $part->baseName(),
                    'variant' => $part->variant,
                    'category' => $part->spare_part_category_id,
                    'brands' => $part->deviceModels->pluck('brand')->unique()->values()->all(),
                    'stock' => (int) ($part->branchBalance?->available ?? 0),
                    'cost' => $part->branchBalance?->last_cost ?? $part->cost_price,
                    'search' => mb_strtolower($part->name.' '.$part->sku.' '.$part->deviceModels->map->label()->join(' ')),
                ])->all(),
            'preselect' => (int) request()->query('sparepart', 0) ?: null,
            'categoryTabs' => $list->categoryTabs(),
            'brandTabs' => $list->brandTabs(null),
            'aliases' => SparePartList::ALIASES,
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

        return $this->toWorkspace('pembelian.show', $purchase)
            ->with('status', 'Pembelian tercatat. Stok cabang ini bertambah dan Modal di katalog diperbarui.');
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
