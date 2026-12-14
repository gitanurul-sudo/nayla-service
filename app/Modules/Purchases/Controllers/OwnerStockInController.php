<?php

namespace App\Modules\Purchases\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Inventory\Models\SparePart;
use App\Modules\Inventory\Models\StockBalance;
use App\Modules\Inventory\Queries\SparePartList;
use App\Modules\Purchases\Models\Supplier;
use App\Modules\Purchases\Requests\StoreSplitStockInRequest;
use App\Modules\Purchases\Services\SplitStockInService;
use App\Support\Branches\Branch;
use App\Support\Branches\OwnerBranchContext;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Str;

/**
 * Owner: catat barang datang lalu bagi ke toko dengan + / − (CR-UJI-32). Barang belum masuk toko
 * mana pun sampai dibagi habis dan disimpan.
 */
class OwnerStockInController extends Controller
{
    public function create(OwnerBranchContext $owner, SparePartList $list): View
    {
        $branches = Branch::query()->where('is_active', true)->orderBy('code')->get(['id', 'code', 'name']);
        $balances = [];
        foreach ($branches as $branch) {
            $balances[$branch->id] = $owner->run($branch, fn () => StockBalance::query()->pluck('available', 'spare_part_id')->all());
        }

        return view('owner.bagi-stok', [
            'branches' => $branches->map(fn ($branch) => [
                'id' => $branch->id,
                'code' => $branch->code,
                'name' => trim((string) preg_replace(['/^Nayla Service\s*[–-]\s*/u', '/^Cabang\s+/iu'], '', $branch->name)) ?: $branch->code,
            ])->values()->all(),
            'suppliers' => Supplier::query()->active()->orderBy('name')->get(['id', 'name']),
            'parts' => SparePart::query()->active()
                ->with('deviceModels:id,brand,name')
                ->orderBy('name')
                ->get(['id', 'spare_part_category_id', 'name', 'variant', 'sku', 'cost_price'])
                ->map(fn (SparePart $part) => [
                    'id' => $part->id,
                    'base' => $part->baseName(),
                    'variant' => $part->variant,
                    'category' => $part->spare_part_category_id,
                    'brands' => $part->deviceModels->pluck('brand')->unique()->values()->all(),
                    'stock' => array_map(fn (array $b) => (int) ($b[$part->id] ?? 0), $balances),
                    'cost' => $part->cost_price,
                    'search' => mb_strtolower($part->name.' '.$part->sku.' '.$part->deviceModels->map->label()->join(' ')),
                ])->all(),
            'categoryTabs' => $list->categoryTabs(),
            'brandTabs' => $list->brandTabs(null),
            'aliases' => SparePartList::ALIASES,
            'token' => (string) Str::uuid(),
            'today' => CarbonImmutable::now(config('orders.number_timezone'))->toDateString(),
            'maxItems' => StoreSplitStockInRequest::MAX_ITEMS,
        ]);
    }

    public function store(StoreSplitStockInRequest $request, SplitStockInService $service): RedirectResponse
    {
        $summary = $service->record(
            $request->validated('supplier_id') !== null ? (int) $request->validated('supplier_id') : null,
            $request->validated('supplier_invoice'),
            $request->purchasedOn(),
            $request->items(),
            $request->validated('note'),
            $request->user(),
            $request->validated('submission_token'),
        );

        $parts = array_map(fn (string $code, int $quantity) => "{$code} {$quantity} pcs", array_keys($summary), $summary);

        return redirect()->route('owner.bagi-stok')
            ->with('status', 'Stok masuk tersimpan dan sudah dibagi: '.implode(', ', $parts).'. Modal di katalog ikut diperbarui.');
    }
}
