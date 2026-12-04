<?php

namespace App\Modules\Inventory\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Inventory\Enums\StockMovementType;
use App\Modules\Inventory\Models\SparePart;
use App\Modules\Inventory\Models\StockMovement;
use App\Modules\Inventory\Queries\CatalogOptions;
use App\Modules\Inventory\Queries\CrossBranchStock;
use App\Modules\Inventory\Queries\SparePartList;
use App\Modules\Inventory\Requests\SaveSparePartRequest;
use App\Support\Branches\TrustedBranchResolver;
use Illuminate\Contracts\View\View;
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

        $parts = $list->paginate($keyword, $categoryId, $deviceModelId, $onlyLow);

        return view('admin.sparepart.index', [
            'parts' => $parts,
            'stockByBranch' => $crossBranch->forParts($parts->getCollection()->modelKeys()),
            'categories' => $options->categories(),
            'deviceModels' => $options->deviceModels(),
            'keyword' => $keyword,
            'categoryId' => $categoryId,
            'deviceModelId' => $deviceModelId,
            'onlyLow' => $onlyLow,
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

    public function store(SaveSparePartRequest $request): RedirectResponse
    {
        $part = DB::transaction(function () use ($request) {
            $part = SparePart::query()->create($request->sparePartData());
            $part->deviceModels()->sync($request->deviceModelIds());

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

    public function update(SaveSparePartRequest $request, SparePart $sparePart): RedirectResponse
    {
        DB::transaction(function () use ($request, $sparePart) {
            $sparePart->update($request->sparePartData());
            $sparePart->deviceModels()->sync($request->deviceModelIds());
        });

        return $this->toWorkspace('sparepart.show', $sparePart)->with('status', 'Sparepart diperbarui.');
    }
}
