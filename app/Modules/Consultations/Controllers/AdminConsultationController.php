<?php

namespace App\Modules\Consultations\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Consultations\Enums\ConsultationStatus;
use App\Modules\Consultations\Models\Consultation;
use App\Modules\Consultations\Queries\ConsultationList;
use App\Modules\Consultations\Services\ConsultationContactService;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Konsultasi Admin (SRS §5.3, §16.8; FR-ADM-CON-01..03, FR-PUB-04/05; CONSULT-01).
 * Semua data ter-scope cabang login: konsultasi cabang lain → 404.
 */
class AdminConsultationController extends Controller
{
    public function index(Request $request, ConsultationList $list): View
    {
        $keyword = trim((string) $request->query('q', ''));
        $status = ConsultationStatus::tryFrom((string) $request->query('status', ''));
        $date = $this->validDate($request->query('tanggal'));

        $consultations = $list->paginate($keyword, $status, $date);

        $selectedId = (int) $request->query('pilih', 0) ?: $consultations->first()?->getKey();
        $selected = $selectedId
            ? Consultation::query()->with(['contactAttempts' => fn ($query) => $query->latest('created_at')->latest('id'), 'contactAttempts.contactor:id,name'])->find($selectedId)
            : null;

        return view('admin.konsultasi', [
            'consultations' => $consultations,
            'counts' => $list->counts(),
            'selected' => $selected,
            'keyword' => $keyword,
            'status' => $status,
            'date' => $date,
            'statuses' => ConsultationStatus::cases(),
        ]);
    }

    /** Foto lampiran: hanya Admin cabang, disk privat, tanpa cache (OD-10(4)). */
    public function photo(Consultation $consultation): StreamedResponse
    {
        abort_unless($consultation->hasPhoto(), 404);

        $disk = Storage::disk($consultation->photo_disk);
        abort_unless($disk->exists($consultation->photo_path), 404);

        return $disk->response($consultation->photo_path, null, [
            'Content-Type' => $consultation->photo_mime,
            'Cache-Control' => 'private, no-store',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    /**
     * Catat upaya kontak lalu buka WhatsApp (form POST target _blank).
     * Status → Sudah Dihubungi pada klik pertama; tidak pernah kembali (CONSULT-01).
     */
    public function contact(Request $request, Consultation $consultation, ConsultationContactService $contacts): RedirectResponse
    {
        $contacts->record($consultation, $request->user());

        return redirect()->away($consultation->whatsappUrl());
    }

    private function validDate(mixed $value): ?string
    {
        return is_string($value) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $value) && checkdate((int) substr($value, 5, 2), (int) substr($value, 8, 2), (int) substr($value, 0, 4))
            ? $value
            : null;
    }
}
