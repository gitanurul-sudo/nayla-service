<?php

namespace App\Modules\Repairs\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Orders\Queries\TechnicianWorkload;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;

/**
 * Dashboard Teknisi (SRS §6.1). Fase 3.2.7: kartu yang bisa dihitung ulang dari
 * DB (FR-TEK-DSH-12, FR-TEK-ANT-08; AC-15) + cuplikan antrean.
 *
 * Ditempatkan di Repairs karena Repairs boleh bergantung ke Orders/Diagnosis,
 * tidak sebaliknya (mencegah circular dependency).
 */
class TechnicianDashboardController extends Controller
{
    public function index(Request $request, TechnicianWorkload $workload): View
    {
        return view('teknisi.dashboard', [
            'counts' => $workload->counts($request->user()),
            'preview' => $workload->queue($request->user(), TechnicianWorkload::DASHBOARD_PREVIEW),
        ]);
    }
}
