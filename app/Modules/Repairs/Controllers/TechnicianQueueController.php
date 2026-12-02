<?php

namespace App\Modules\Repairs\Controllers;

use App\Http\Controllers\Controller;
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
        return view('teknisi.antrean', [
            'orders' => $workload->queue($request->user()),
            'awaitingCheck' => $board->awaitingCheckIds(),
        ]);
    }
}
