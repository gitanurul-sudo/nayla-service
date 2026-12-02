<?php

namespace App\Modules\Customers\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Customers\Contracts\CustomerInsights;
use App\Modules\Customers\Models\Customer;
use App\Modules\Customers\Queries\CustomersByPhone;
use App\Modules\Customers\Requests\SaveCustomerRequest;
use App\Support\WhatsApp\WhatsAppNumber;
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

    public function index(Request $request, CustomerInsights $insights): View
    {
        $keyword = mb_substr(trim((string) $request->query('q', '')), 0, 100);
        $segment = in_array($request->query('segmen'), CustomerInsights::SEGMENTS, true) ? (string) $request->query('segmen') : '';

        $customers = Customer::query()
            ->search($keyword)
            ->when($segment !== '', fn ($query) => $insights->applySegment($query, $segment))
            ->latest('id')
            ->paginate(self::PER_PAGE)
            ->withQueryString();

        $stats = $insights->stats();

        return view('admin.pelanggan', [
            'customers' => $customers,
            'keyword' => $keyword,
            'segment' => $segment,
            'stats' => $stats,
            'summaries' => $insights->summaries($customers->getCollection()->map(fn (Customer $c) => (int) $c->getKey())->all()),
            'total' => $stats['total'],
        ]);
    }

    public function create(Request $request, CustomersByPhone $customersByPhone): View
    {
        return $this->form(new Customer, $request, $customersByPhone);
    }

    public function store(SaveCustomerRequest $request): RedirectResponse
    {
        $customer = Customer::query()->create($request->customerData());

        return redirect()
            ->route('admin.pelanggan.show', $customer)
            ->with('status', 'Pelanggan berhasil ditambahkan.');
    }

    public function show(Customer $customer, CustomerInsights $insights): View
    {
        return view('admin.pelanggan.detail', [
            'customer' => $customer,
            'summary' => $insights->summaries([(int) $customer->getKey()])[(int) $customer->getKey()] ?? null,
        ]);
    }

    public function edit(Request $request, Customer $customer, CustomersByPhone $customersByPhone): View
    {
        return $this->form($customer, $request, $customersByPhone);
    }

    public function update(SaveCustomerRequest $request, Customer $customer): RedirectResponse
    {
        $customer->update($request->customerData());

        return redirect()
            ->route('admin.pelanggan.show', $customer)
            ->with('status', 'Data pelanggan berhasil diperbarui.');
    }

    /**
     * Form tambah/edit. Bila validasi sebelumnya menolak karena nomor sudah dipakai
     * profil lain (H3/H3a), tampilkan profil tersebut dan kotak konfirmasi.
     */
    private function form(Customer $customer, Request $request, CustomersByPhone $customersByPhone): View
    {
        $sharedPhone = null;
        $sharedPhoneMatches = collect();
        $errors = $request->session()->get('errors');

        if ($errors !== null && $errors->has(SaveCustomerRequest::CONFIRM_FIELD)) {
            $sharedPhone = WhatsAppNumber::normalize((string) $request->old('phone', ''));

            if ($sharedPhone !== null) {
                $sharedPhoneMatches = $customersByPhone->find($sharedPhone, $customer->exists ? $customer->getKey() : null);
            }
        }

        return view('admin.pelanggan.form', [
            'customer' => $customer,
            'sharedPhone' => $sharedPhone,
            'sharedPhoneMatches' => $sharedPhoneMatches,
        ]);
    }
}
