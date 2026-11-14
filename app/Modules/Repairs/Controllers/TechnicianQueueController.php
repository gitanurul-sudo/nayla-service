<?php

namespace App\Modules\Repairs\Controllers;

use App\Http\Controllers\Controller;
use Illuminate\Contracts\View\View;

/**
 * Antrean Saya Teknisi (SRS §6.2): tugas diagnosis dan pekerjaan perbaikan.
 * Ditempatkan di Repairs dengan alasan yang sama seperti dashboard teknisi.
 */
class TechnicianQueueController extends Controller
{
    public function index(): View
    {
        return view('teknisi.antrean');
    }
}
