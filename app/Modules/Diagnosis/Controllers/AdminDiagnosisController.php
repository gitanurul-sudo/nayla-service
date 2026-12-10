<?php

namespace App\Modules\Diagnosis\Controllers;

use App\Modules\Diagnosis\Models\Quote;
use App\Modules\Diagnosis\Queries\DiagnosisPage;
use App\Modules\Diagnosis\Queries\DiagnosisReviewQueue;
use App\Modules\Diagnosis\Requests\SaveDiagnosisRequest;
use App\Modules\Orders\Models\Order;
use Illuminate\Contracts\View\View;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;

/**
 * Diagnosis dari sisi Admin (Slice 3A; keputusan 2a, 3b).
 * Admin mengisi form yang sama, mengoreksi saat review (versi baru), menyetujui, meminta revisi,
 * atau membuka lagi diagnosis yang sudah disetujui. Pesanan ter-scope cabang + OrderPolicy::manage.
 */
class AdminDiagnosisController extends DiagnosisActionsController
{
    public function index(DiagnosisReviewQueue $queue): View
    {
        return view('admin.diagnosis.index', ['diagnoses' => $queue->paginate()]);
    }

    /** Badge antrean review; dipolling 60 detik dan berhenti saat tab tersembunyi (keputusan 3b). */
    public function count(DiagnosisReviewQueue $queue): JsonResponse
    {
        return response()->json(['count' => $queue->count()])->header('Cache-Control', 'private, no-store');
    }

    public function show(Order $order, DiagnosisPage $page): View
    {
        $this->authorizeWork($order);

        return view('admin.diagnosis.show', $page->build($order, $this->workflow->find($order), true) + [
            'quotes' => Quote::query()->where('order_id', $order->getKey())
                ->with(['decision.recorder:id,name', 'sender:id,name'])
                ->orderByDesc('version_number')
                ->get(),
            'quoteToken' => (string) Str::uuid(),
        ]);
    }

    public function correct(SaveDiagnosisRequest $request, Order $order): RedirectResponse|JsonResponse
    {
        $this->authorizeWork($order);

        return $this->respond($request, $order, 'Koreksi tersimpan sebagai versi baru.', fn () => $this->workflow->correct(
            $order, $request->diagnosisData(), $request->lockVersion(), $request->user(),
        ));
    }

    public function approve(Request $request, Order $order): RedirectResponse|JsonResponse
    {
        $this->authorizeWork($order);
        $lock = (int) $request->validate(['lock_version' => ['required', 'integer', 'min:0']])['lock_version'];

        return $this->respond($request, $order, 'Diagnosis disetujui.', fn () => $this->workflow->approve($order, $lock, $request->user()));
    }

    public function revise(Request $request, Order $order): RedirectResponse|JsonResponse
    {
        $this->authorizeWork($order);
        $data = $request->validate([
            'lock_version' => ['required', 'integer', 'min:0'],
            'note' => ['required', 'string', 'max:1000'],
        ], ['note.required' => 'Catatan revisi wajib diisi.']);

        return $this->respond($request, $order, 'Diagnosis dikembalikan ke Teknisi untuk direvisi.', fn () => $this->workflow->requestRevision(
            $order, $data['note'], (int) $data['lock_version'], $request->user(),
        ));
    }

    protected function authorizeWork(Order $order): void
    {
        Gate::authorize('manage', $order);
    }

    protected function showRoute(Order $order): string
    {
        return route('admin.diagnosis.show', $order);
    }

    protected function afterWalkInRoute(Order $order): string
    {
        return route('admin.pesanan.show', $order);
    }
}
