<?php

namespace App\Modules\Repairs\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Orders\Queries\TechnicianWorkload;
use App\Modules\Repairs\Queries\RepairBoard;
use App\Modules\Repairs\Queries\TechnicianDashboardStats;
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
    public function index(Request $request, TechnicianWorkload $workload, RepairBoard $board, TechnicianDashboardStats $stats): View
    {
        // Slice 5B (FR-TEK-DSH-03): Selesai Minggu Ini = perbaikan teknis selesai minggu ini.
        // Slice 8A (FR-TEK-DSH-02/05/06/07): kartu diagnosis/perbaikan + grafik mingguan.
        $user = $request->user();

        return view('teknisi.dashboard', [
            'counts' => ['finished' => $board->finishedThisWeek($user)] + $stats->cards($user) + $workload->counts($user),
            'weekly' => $stats->weeklyDiagnoses($user),
            'preview' => $workload->queue($user, TechnicianWorkload::DASHBOARD_PREVIEW),
            'awaitingCheck' => $board->awaitingCheckIds(),
        ]);
    }
}
