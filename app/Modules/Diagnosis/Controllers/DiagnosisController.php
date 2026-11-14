<?php

namespace App\Modules\Diagnosis\Controllers;

use App\Http\Controllers\Controller;
use Illuminate\Contracts\View\View;

/**
 * Form Diagnosis Perangkat untuk Teknisi (SRS §6.3, §16.7).
 */
class DiagnosisController extends Controller
{
    public function index(): View
    {
        return view('teknisi.diagnosis');
    }
}
