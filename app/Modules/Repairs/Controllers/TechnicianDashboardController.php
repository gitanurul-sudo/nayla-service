<?php

namespace App\Modules\Repairs\Controllers;

use App\Http\Controllers\Controller;
use Illuminate\Contracts\View\View;

/**
 * Dashboard Teknisi (SRS §6.1).
 *
 * Halaman ini membutuhkan data Diagnosis dan Repairs. Ditempatkan di Repairs
 * karena Repairs boleh bergantung ke Diagnosis, tidak sebaliknya
 * (mencegah circular dependency).
 */
class TechnicianDashboardController extends Controller
{
    public function index(): View
    {
        return view('teknisi.dashboard');
    }
}
