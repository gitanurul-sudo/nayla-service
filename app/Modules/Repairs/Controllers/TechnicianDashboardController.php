<?php

namespace App\Modules\Repairs\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Orders\Queries\OrderDateFilter;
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
    public const PRESETS = ['hari_ini', 'kemarin', '7_hari', '30_hari'];

    public function index(Request $request, TechnicianWorkload $workload, RepairBoard $board, TechnicianDashboardStats $stats): View
    {
        // Slice 5B (FR-TEK-DSH-03): Selesai Minggu Ini = perbaikan teknis selesai minggu ini.
        // Slice 8A (FR-TEK-DSH-02/05/06/07): kartu diagnosis/perbaikan + grafik mingguan.
        // CR-UJI-18: kartu Selesai + grafik ikut filter tanggal (bawaan 7 hari); kartu antrean = keadaan sekarang.
        $user = $request->user();
        $period = OrderDateFilter::fromRequest($request, '7_hari', self::PRESETS);
        [$start, $end] = $period->utcRange();
        // CR-UJI-24: HP selesai dikerjakan akun ini yang masih menunggu pelanggan (keadaan sekarang).
        $ready = $workload->readyForPickup($user);

        return view('teknisi.dashboard', [
            'counts' => ['finished' => $board->finishedBetween($user, $start, $end)] + $stats->cards($user) + $workload->counts($user),
            'weekly' => $stats->diagnosesPerDay($user, $period->from, $period->to),
            'period' => $period,
            'presets' => self::PRESETS,
            'preview' => $workload->queue($user, TechnicianWorkload::DASHBOARD_PREVIEW),
            'awaitingCheck' => $board->awaitingCheckIds(),
            'ready' => ['count' => $ready->count(), 'oldest' => $ready->first()?->created_at],
        ]);
    }
}
