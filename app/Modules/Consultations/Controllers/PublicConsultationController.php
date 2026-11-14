<?php

namespace App\Modules\Consultations\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Consultations\Requests\StoreConsultationRequest;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;

/**
 * Form konsultasi publik (SRS §4 FR-PUB-02..03).
 */
class PublicConsultationController extends Controller
{
    public function store(StoreConsultationRequest $request): RedirectResponse
    {
        // Demo: belum menyimpan data konsultasi (penyimpanan dikerjakan pada fase modul Consultations).
        return redirect()
            ->route('customer.konsultasi.sukses');
    }

    public function success(): View
    {
        return view('customer.konsultasi-sukses');
    }
}
