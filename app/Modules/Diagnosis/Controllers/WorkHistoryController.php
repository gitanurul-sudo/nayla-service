<?php

namespace App\Modules\Diagnosis\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Orders\Queries\TechnicianWorkload;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;

/**
 * Riwayat Pekerjaan akun Teknisi (SRS §6.4; D5, G1b; AC-17): penugasan yang
 * sudah berakhir, baca-saja, informasi minimum tanpa data pelanggan.
 */
class WorkHistoryController extends Controller
{
    public function index(Request $request, TechnicianWorkload $workload): View
    {
        return view('teknisi.riwayat', [
            'assignments' => $workload->history($request->user()),
        ]);
    }
}
