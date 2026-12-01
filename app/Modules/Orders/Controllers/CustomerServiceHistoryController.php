<?php

namespace App\Modules\Orders\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Customers\Models\Customer;
use App\Modules\Orders\Queries\CustomerServiceHistory;
use Illuminate\Contracts\View\View;

/**
 * "Lihat Semua Riwayat" satu profil — hanya pesanan cabang login (H1, H2, AR-1).
 * Milik Orders; view Customers tidak bergantung ke sini (AR-2).
 */
class CustomerServiceHistoryController extends Controller
{
    public function __invoke(Customer $customer, CustomerServiceHistory $history): View
    {
        return view('admin.pesanan.riwayat-pelanggan', [
            'customer' => $customer,
            'orders' => $history->paginate((int) $customer->getKey()),
        ]);
    }
}
