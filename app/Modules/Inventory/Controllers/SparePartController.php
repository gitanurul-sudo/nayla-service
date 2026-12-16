<?php

namespace App\Modules\Inventory\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Inventory\Enums\StockMovementType;
use App\Modules\Inventory\Models\SparePart;
use App\Modules\Inventory\Models\SparePartPriceChange;
use App\Modules\Inventory\Models\StockMovement;
use App\Modules\Inventory\Queries\CatalogOptions;
use App\Modules\Inventory\Queries\CrossBranchStock;
use App\Modules\Inventory\Queries\SparePartList;
use App\Modules\Inventory\Requests\SaveSparePartRequest;
use App\Modules\Inventory\Requests\StoreVariantRequest;
use App\Modules\Inventory\Requests\UpdatePricesRequest;
use App\Modules\Inventory\Services\PriceUpdate;
use App\Support\Branches\TrustedBranchResolver;
use Illuminate\Contracts\View\View;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Katalog sparepart + stok (Inventori Dasar; FR-ADM-INV-01/02/05/07/11).
 * Katalog global; stok & ledger cabang login; stok cabang lain hanya angka (CrossBranchStock).
 * Tanpa hapus: sparepart dinonaktifkan.
 */
class SparePartController extends Controller
{
    public function index(Request $request, SparePartList $list, CatalogOptions $options, CrossBranchStock $crossBranch, TrustedBranchResolver $branches): View
    {
        $keyword = trim((string) $request->query('q', ''));
        $categoryId = (int) $request->query('kategori', 0) ?: null;
        $deviceModelId = (int) $request->query('model', 0) ?: null;
        $onlyLow = $request->boolean('menipis');
        $noPrice = $request->boolean('tanpa_harga');
        $brandTabs = $list->brandTabs($categoryId);
        // ?merek= dicocokkan dengan daftar merek yang ada (huruf besar/kecil bebas).
        $brand = collect($brandTabs)->first(fn ($tab) => strcasecmp($tab['name'], (string) $request->query('merek')) === 0)['name'] ?? null;

        $parts = $list->paginate($keyword, $categoryId, $deviceModelId, $onlyLow, $brand, $noPrice);

        return view('admin.sparepart.index', [
            'parts' => $parts,
            'stockByBranch' => $crossBranch->forParts($parts->getCollection()->modelKeys()),
            'categoryTabs' => $list->categoryTabs(),
            'brandTabs' => $brandTabs,
            'brand' => $brand,
            'keyword' => $keyword,
            'categoryId' => $categoryId,
            'deviceModelId' => $deviceModelId,
            'onlyLow' => $onlyLow,
            'noPrice' => $noPrice,
            'branchId' => $branches->forRead(),
        ]);
    }

    public function create(CatalogOptions $options): View
    {
        return view('admin.sparepart.form', [
            'part' => new SparePart(['is_active' => true]), // min_stock awal 2 (Slice 12A)
            'categories' => $options->categories(),
            'deviceModels' => $options->deviceModels(),
            'selectedModels' => [],
        ]);
    }

    public function store(SaveSparePartRequest $request, PriceUpdate $prices): RedirectResponse
    {
        $part = DB::transaction(function () use ($request, $prices) {
            $part = SparePart::query()->create($request->sparePartData());
            $part->deviceModels()->sync($request->deviceModelIds());
            $prices->apply($part, $request->prices(), $request->user());

            return $part;
        });

        return $this->toWorkspace('sparepart.show', $part)->with('status', 'Sparepart ditambahkan. Catat stok awal cabang ini di bawah.');
    }

    public function show(Request $request, SparePart $sparePart, CrossBranchStock $crossBranch, TrustedBranchResolver $branches): View
    {
        $sparePart->load(['category:id,name', 'deviceModels:id,brand,name', 'branchBalance:id,spare_part_id,available,damaged,last_cost']);

        return view('admin.sparepart.show', [
            'part' => $sparePart,
            'branches' => $crossBranch->forParts([$sparePart->id])->get($sparePart->id),
            'branchId' => $branches->forRead(),
            'movements' => StockMovement::query()
                ->where('spare_part_id', $sparePart->id)
                ->with('creator:id,name')
                ->latest('created_at')->latest('id')
                ->paginate(20),
            'canInitialize' => ! $sparePart->movements()->exists(),
            'priceChanges' => SparePartPriceChange::query()->where('spare_part_id', $sparePart->id)
                ->with('changer:id,name')->latest('id')->limit(10)->get(),
            'types' => StockMovementType::manualCases(),
            'token' => (string) Str::uuid(),
        ]);
    }

    public function edit(SparePart $sparePart, CatalogOptions $options): View
    {
        return view('admin.sparepart.form', [
            'part' => $sparePart,
            'categories' => $options->categories(),
            'deviceModels' => $options->deviceModels(),
            'selectedModels' => $sparePart->deviceModels()->pluck('device_models.id')->all(),
        ]);
    }

    public function update(SaveSparePartRequest $request, SparePart $sparePart, PriceUpdate $prices): RedirectResponse
    {
        DB::transaction(function () use ($request, $sparePart, $prices) {
            $sparePart->update($request->sparePartData());
            $sparePart->deviceModels()->sync($request->deviceModelIds());
            $prices->apply($sparePart, $request->prices(), $request->user());
        });

        return $this->toWorkspace('sparepart.show', $sparePart)->with('status', 'Sparepart diperbarui.');
    }

    /**
     * Kualitas baru dari barang yang sudah ada (CR-UJI-12), dipanggil dari form Stok Masuk.
     * Menyalin kategori, nama barang, stok min, dan tipe HP; mengembalikan data untuk daftar pilih.
     */
    public function storeVariant(StoreVariantRequest $request, SparePart $sparePart, PriceUpdate $prices): JsonResponse
    {
        $part = DB::transaction(function () use ($request, $sparePart, $prices) {
            $part = SparePart::query()->create([
                'spare_part_category_id' => $sparePart->spare_part_category_id,
                'name' => (string) $request->validated('full_name'),
                'variant' => $request->validated('variant'),
                'min_stock' => $sparePart->min_stock,
                'is_active' => true,
            ]);
            $part->deviceModels()->sync($sparePart->deviceModels()->pluck('device_models.id'));
            $prices->apply($part, $request->prices(), $request->user());

            return $part->load('deviceModels:id,brand,name');
        });

        return response()->json([
            'id' => $part->id,
            'name' => $part->name,
            'base' => $part->baseName(),
            'variant' => $part->variant,
            'category' => $part->spare_part_category_id,
            'brands' => $part->deviceModels->pluck('brand')->unique()->values()->all(),
            'stock' => 0,
            'cost' => $part->cost_price,
            'search' => mb_strtolower($part->name.' '.$part->deviceModels->map->label()->join(' ')),
        ], 201);
    }

    /** Stok minimum dari halaman detail; berlaku untuk semua cabang. */
    public function updateMinStock(Request $request, SparePart $sparePart): RedirectResponse
    {
        $data = $request->validate(
            ['min_stock' => ['required', 'integer', 'min:0', 'max:100000']],
            ['min_stock.*' => 'Stok minimum harus angka 0 sampai 100.000.'],
        );
        $sparePart->forceFill(['min_stock' => (int) $data['min_stock']])->save();

        return $this->toWorkspace('sparepart.show', $sparePart)
            ->with('status', "Stok minimum {$sparePart->baseName()} jadi {$sparePart->min_stock} pcs.");
    }

    /** Ubah harga langsung dari baris katalog; kembali ke daftar yang sama (filter tetap). */
    public function updatePrices(UpdatePricesRequest $request, SparePart $sparePart, PriceUpdate $prices): RedirectResponse
    {
        $changed = $prices->apply($sparePart, $request->prices(), $request->user());

        return redirect()->to(strtok(url()->previous(), '#').'#part-'.$sparePart->getKey())
            ->with('status', $changed ? "Harga {$sparePart->baseName()} disimpan." : 'Harga tidak berubah.');
    }
}
