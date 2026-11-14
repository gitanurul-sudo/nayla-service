<?php

namespace App\Modules\Orders\Controllers;

use App\Http\Controllers\Controller;
use Illuminate\Contracts\View\View;

/**
 * Daftar dan pencatatan pesanan servis (SRS §5.2).
 */
class OrderController extends Controller
{
    public function index(): View
    {
        return view('admin.pesanan');
    }
}
