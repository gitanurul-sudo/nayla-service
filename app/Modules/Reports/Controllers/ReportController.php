<?php

namespace App\Modules\Reports\Controllers;

use App\Http\Controllers\Controller;
use Illuminate\Contracts\View\View;

/**
 * Laporan keuangan dan inventori (SRS §5.6, §15, §16.13).
 */
class ReportController extends Controller
{
    public function index(): View
    {
        return view('admin.laporan');
    }
}
