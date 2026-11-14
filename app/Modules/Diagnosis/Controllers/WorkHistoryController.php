<?php

namespace App\Modules\Diagnosis\Controllers;

use App\Http\Controllers\Controller;
use Illuminate\Contracts\View\View;

/**
 * Riwayat Pekerjaan Teknisi (SRS §6.4).
 */
class WorkHistoryController extends Controller
{
    public function index(): View
    {
        return view('teknisi.riwayat');
    }
}
