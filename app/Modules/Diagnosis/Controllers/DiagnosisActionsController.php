<?php

namespace App\Modules\Diagnosis\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Diagnosis\Models\Diagnosis;
use App\Modules\Diagnosis\Requests\SaveDiagnosisRequest;
use App\Modules\Diagnosis\Services\DiagnosisWorkflow;
use App\Modules\Diagnosis\Services\StaleDiagnosisException;
use App\Modules\Diagnosis\Services\WalkInDecision;
use App\Modules\Orders\Models\Order;
use App\Modules\Orders\Requests\AddOrderPhotosRequest;
use App\Modules\Orders\Services\AdditionalPhotoService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

/**
 * Aksi diagnosis bersama Teknisi & Admin (keputusan 2a): mulai, simpan draft (manual/otomatis),
 * kirim ke Admin, unggah foto diagnosis. Subkelas menentukan otorisasi dan route halaman.
 *
 * Simpan dengan versi basi → form biasa kembali dengan pesan; simpan otomatis (JSON) → 409.
 */
abstract class DiagnosisActionsController extends Controller
{
    public function __construct(protected readonly DiagnosisWorkflow $workflow) {}

    abstract protected function authorizeWork(Order $order): void;

    abstract protected function showRoute(Order $order): string;

    public function start(Request $request, Order $order): RedirectResponse
    {
        $this->authorizeWork($order);
        $this->workflow->start($order, $request->user());

        return redirect()->to($this->showRoute($order))->with('status', 'Diagnosis dimulai.');
    }

    public function draft(SaveDiagnosisRequest $request, Order $order): RedirectResponse|JsonResponse
    {
        $this->authorizeWork($order);

        return $this->respond($request, $order, 'Draft tersimpan.', fn () => $this->workflow->saveDraft(
            $order, $request->diagnosisData(), $request->lockVersion(), $request->user(),
        ));
    }

    public function submit(SaveDiagnosisRequest $request, Order $order): RedirectResponse|JsonResponse
    {
        $this->authorizeWork($order);

        return $this->respond($request, $order, 'Diagnosis dikirim ke Admin untuk direview.', fn () => $this->workflow->submit(
            $order, $request->diagnosisData(), $request->lockVersion(), $request->user(),
        ));
    }

    /** Pelanggan menunggu di toko: simpan diagnosis + catat jawaban pelanggan sekaligus. */
    public function walkIn(SaveDiagnosisRequest $request, Order $order, WalkInDecision $walkIn): RedirectResponse
    {
        $this->authorizeWork($order);
        $input = $request->validate([
            'decision' => ['required', 'in:setuju,tolak'],
            'reason' => ['nullable', 'string', 'max:500'],
        ], ['decision.required' => 'Pilih pelanggan setuju atau menolak.']);

        try {
            $walkIn->decide($order, $request->diagnosisData(), $request->lockVersion(), $input['decision'], $input['reason'] ?? null, $request->user());
        } catch (StaleDiagnosisException $e) {
            return redirect()->to($this->showRoute($order))->withInput()->withErrors(['diagnosis' => $e->getMessage()]);
        }

        return redirect()->to($this->afterWalkInRoute($order))->with('status', $input['decision'] === 'setuju'
            ? 'Pelanggan setuju. Pesanan masuk Dalam Perbaikan, silakan dikerjakan.'
            : 'Pelanggan menolak. Pesanan dibatalkan, HP dikembalikan lewat Admin.');
    }

    /** Halaman tujuan setelah keputusan langsung (diagnosis sudah terkunci). */
    protected function afterWalkInRoute(Order $order): string
    {
        return $this->showRoute($order);
    }

    public function photos(AddOrderPhotosRequest $request, Order $order, AdditionalPhotoService $photos): RedirectResponse
    {
        $this->authorizeWork($order);

        $diagnosis = $this->workflow->find($order);
        if ($diagnosis === null || ! $diagnosis->status->isEditableDraft()) {
            throw ValidationException::withMessages(['photos' => 'Foto diagnosis hanya bisa ditambah saat diagnosis masih draft.']);
        }

        $count = $photos->addDiagnosis($order, $request->photos(), $request->user());

        return redirect()->to($this->showRoute($order))->with('status', "{$count} foto diagnosis tersimpan.");
    }

    /**
     * @param  callable(): Diagnosis  $action
     */
    protected function respond(Request $request, Order $order, string $message, callable $action): RedirectResponse|JsonResponse
    {
        try {
            $diagnosis = $action();
        } catch (StaleDiagnosisException $e) {
            if ($request->expectsJson()) {
                return response()->json(['message' => $e->getMessage()], 409);
            }

            return redirect()->to($this->showRoute($order))->withInput()->withErrors(['diagnosis' => $e->getMessage()]);
        }

        if ($request->expectsJson()) {
            return response()->json([
                'message' => $message,
                'lock_version' => $diagnosis->lock_version,
                'status' => $diagnosis->status->label(),
                'saved_at' => now()->setTimezone(config('orders.number_timezone'))->format('H:i'),
            ]);
        }

        return redirect()->to($this->showRoute($order))->with('status', $message);
    }
}
