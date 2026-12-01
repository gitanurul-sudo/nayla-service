<?php

namespace App\Modules\Orders\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Orders\Models\Order;
use Illuminate\Contracts\View\View;

/**
 * Daftar dan detail pesanan servis (SRS §5.2).
 *
 * Detail di 3.2.4 = ringkasan hasil penerimaan (tujuan redirect setelah simpan).
 * Detail lengkap, foto, koreksi, dan nilai akses menyusul di 3.2.5.
 * Pesanan cabang lain → 404 lewat global scope BelongsToBranch.
 */
class OrderController extends Controller
{
    public function index(): View
    {
        return view('admin.pesanan');
    }

    public function show(Order $order): View
    {
        $order->load(['customer:id,name,phone', 'serviceCategory:id,name', 'receiver:id,name', 'deviceAccess:id,order_id,method'])
            ->loadCount('photos');

        return view('admin.pesanan.show', ['order' => $order]);
    }
}
