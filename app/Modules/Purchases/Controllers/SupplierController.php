<?php

namespace App\Modules\Purchases\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Purchases\Models\Supplier;
use App\Modules\Purchases\Requests\SaveSupplierRequest;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;

/** Master supplier global (OD-16): tambah, ubah, aktif/nonaktif. Tanpa hapus. */
class SupplierController extends Controller
{
    public function index(): View
    {
        return view('admin.supplier.index', [
            'suppliers' => Supplier::query()->orderByDesc('is_active')->orderBy('name')->get(),
        ]);
    }

    public function store(SaveSupplierRequest $request): RedirectResponse
    {
        $supplier = Supplier::query()->create($request->validated());

        return redirect()->route('admin.supplier')->with('status', 'Supplier "'.$supplier->name.'" ditambahkan.');
    }

    public function edit(Supplier $supplier): View
    {
        return view('admin.supplier.edit', ['supplier' => $supplier]);
    }

    public function update(SaveSupplierRequest $request, Supplier $supplier): RedirectResponse
    {
        $supplier->update($request->validated());

        return redirect()->route('admin.supplier')->with('status', 'Supplier "'.$supplier->name.'" diperbarui.');
    }

    public function toggle(Supplier $supplier): RedirectResponse
    {
        $supplier->forceFill(['is_active' => ! $supplier->is_active])->save();

        return back()->with('status', 'Supplier "'.$supplier->name.'" '.($supplier->is_active ? 'diaktifkan.' : 'dinonaktifkan.'));
    }
}
