<?php

namespace App\Modules\Consultations\Controllers;

use App\Http\Controllers\Controller;
use Illuminate\Contracts\View\View;

/**
 * Konsultasi Admin (SRS §5.3, §16.8).
 */
class AdminConsultationController extends Controller
{
    public function index(): View
    {
        return view('admin.konsultasi');
    }
}
