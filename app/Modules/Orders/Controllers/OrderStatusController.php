<?php

namespace App\Modules\Orders\Controllers;

use App\Http\Controllers\Controller;
use Illuminate\Contracts\View\View;

/**
 * Update Status, review diagnosis, dan serah terima (SRS §5.4).
 * Halaman dimiliki Orders; data diagnosis/penawaran/publikasi/pembayaran
 * akan diambil dari modul pemiliknya masing-masing.
 */
class OrderStatusController extends Controller
{
    public function index(): View
    {
        return view('admin.update-status');
    }
}
