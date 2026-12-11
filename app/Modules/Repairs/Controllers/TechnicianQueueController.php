<?php

namespace App\Modules\Repairs\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Orders\Queries\OrderDateFilter;
use App\Modules\Orders\Queries\TechnicianWorkload;
use App\Modules\Repairs\Queries\RepairBoard;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;

/**
 * Antrean akun Teknisi (SRS §6.2; FR-TEK-ANT-01/12; AC-15): penugasan aktif di
 * cabangnya, Prioritas Tinggi dulu lalu waktu dibuat.
 * Ditempatkan di Repairs dengan alasan yang sama seperti dashboard teknisi.
 */
class TechnicianQueueController extends Controller
{
    public function index(Request $request, TechnicianWorkload $workload, RepairBoard $board): View
    {
        // CR-UJI-18: filter tanggal diterima (bawaan semua tanggal: pesanan lama yang belum selesai tetap tampil).
        $period = OrderDateFilter::fromRequest($request);

        return view('teknisi.antrean', [
            'orders' => $period->filterReceived($workload->queue($request->user())),
            'ready' => $period->filterReceived($workload->readyForPickup($request->user())),
            'period' => $period,
            'awaitingCheck' => $board->awaitingCheckIds(),
        ]);
    }
}
