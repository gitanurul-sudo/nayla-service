<?php

namespace App\Modules\Customers\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Customers\Models\Customer;
use App\Modules\Customers\Requests\SaveCustomerRequest;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/**
 * Manajemen pelanggan (SRS §5.5). Data global lintas cabang; hanya Admin
 * (dijaga middleware role:admin pada grup route Admin). Tidak ada aksi hapus.
 */
class CustomerController extends Controller
{
    public const PER_PAGE = 15;

    public function index(Request $request): View
    {
        $keyword = mb_substr(trim((string) $request->query('q', '')), 0, 100);

        $customers = Customer::query()
            ->search($keyword)
            ->latest('id')
            ->paginate(self::PER_PAGE)
            ->withQueryString();

        return view('admin.pelanggan', [
            'customers' => $customers,
            'keyword' => $keyword,
            'total' => Customer::query()->count(),
        ]);
    }

    public function create(): View
    {
        return view('admin.pelanggan.form', ['customer' => new Customer]);
    }

    public function store(SaveCustomerRequest $request): RedirectResponse
    {
        $customer = Customer::query()->create($request->customerData());

        return redirect()
            ->route('admin.pelanggan.show', $customer)
            ->with('status', 'Pelanggan berhasil ditambahkan.');
    }

    public function show(Customer $customer): View
    {
        return view('admin.pelanggan.detail', ['customer' => $customer]);
    }

    public function edit(Customer $customer): View
    {
        return view('admin.pelanggan.form', ['customer' => $customer]);
    }

    public function update(SaveCustomerRequest $request, Customer $customer): RedirectResponse
    {
        $customer->update($request->customerData());

        return redirect()
            ->route('admin.pelanggan.show', $customer)
            ->with('status', 'Data pelanggan berhasil diperbarui.');
    }
}
