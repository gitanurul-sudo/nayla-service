<?php

namespace App\Modules\Inventory\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Inventory\Models\SparePart;
use App\Modules\Inventory\Requests\StoreStockMovementRequest;
use App\Modules\Inventory\Services\StockMovementService;
use Illuminate\Http\RedirectResponse;

/** Catat stok awal / penyesuaian di cabang login (§14.4.5; FR-ADM-INV-02/03). */
class StockMovementController extends Controller
{
    public function store(StoreStockMovementRequest $request, SparePart $sparePart, StockMovementService $stock): RedirectResponse
    {
        $movement = $stock->record(
            $sparePart,
            $request->movementType(),
            (int) $request->validated('quantity'),
            $request->validated('reason'),
            $request->user(),
            $request->validated('submission_token'),
        );

        return redirect()
            ->route('admin.sparepart.show', $sparePart)
            ->with('status', $movement->type->label().' tercatat. Stok cabang ini sekarang '.$movement->balance_after.' pcs.');
    }
}
