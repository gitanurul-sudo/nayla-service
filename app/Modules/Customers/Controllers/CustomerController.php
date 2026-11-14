<?php

namespace App\Modules\Customers\Controllers;

use App\Http\Controllers\Controller;
use Illuminate\Contracts\View\View;

/**
 * Database pelanggan servis (SRS §5.5).
 */
class CustomerController extends Controller
{
    public function index(): View
    {
        return view('admin.pelanggan');
    }
}
