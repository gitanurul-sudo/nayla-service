<?php

namespace App\Modules\Consultations\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Consultations\Requests\StoreConsultationRequest;
use App\Modules\Consultations\Services\ConsultationSubmissionService;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;

/**
 * Form konsultasi publik (FR-PUB-02..03, FR-PUB-06; §9.3).
 *
 * - Throttle `consultations` di route (5 / 10 menit / IP).
 * - Honeypot `website` terisi → dianggap bot: tampil sukses, TIDAK disimpan.
 * - Tidak membuat pelanggan/pesanan. Hanya kode KS yang di-flash ke halaman sukses.
 */
class PublicConsultationController extends Controller
{
    public function store(StoreConsultationRequest $request, ConsultationSubmissionService $service): RedirectResponse
    {
        if ($request->isBot()) {
            return redirect()->route('customer.konsultasi.sukses');
        }

        $consultation = $service->submit(
            $request->safe()->only(['nama', 'whatsapp', 'model_hp', 'keluhan']),
            $request->file('foto'),
        );

        return redirect()
            ->route('customer.konsultasi.sukses')
            ->with('consultation_code', $consultation->code);
    }

    public function success(): View
    {
        return view('customer.konsultasi-sukses', [
            'code' => session('consultation_code'),
        ]);
    }
}
