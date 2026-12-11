<?php

namespace App\Modules\Diagnosis\Controllers;

use App\Modules\Diagnosis\Models\Diagnosis;
use App\Modules\Diagnosis\Queries\DiagnosisPage;
use App\Modules\Orders\Enums\ServiceStatus;
use App\Modules\Orders\Models\Order;
use App\Modules\Orders\Queries\OrderDateFilter;
use App\Modules\Orders\Queries\TechnicianWorkload;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

/**
 * Diagnosis untuk akun Teknisi (Slice 3A; §6.3, §16.7, G11b).
 * Hanya pesanan dengan penugasan AKTIF akun ini (viewSensitiveAsTechnician); selain itu 404.
 * Teknisi tidak menyetujui diagnosis dan tidak mengubah status pesanan (D11/D14).
 */
class DiagnosisController extends DiagnosisActionsController
{
    /** Daftar pesanan Dalam Pemeriksaan milik akun ini beserta status diagnosisnya. */
    public function index(Request $request, TechnicianWorkload $workload): View
    {
        $period = OrderDateFilter::fromRequest($request);
        $orders = $period->filterReceived($workload->queue($request->user())
            ->filter(fn (Order $order) => in_array($order->service_status, [ServiceStatus::BaruDicatat, ServiceStatus::DalamPemeriksaan], true)));

        $diagnoses = Diagnosis::query()
            ->whereIn('order_id', $orders->modelKeys())
            ->get(['id', 'order_id', 'status', 'revision_note'])
            ->keyBy('order_id');

        return view('teknisi.diagnosis', ['orders' => $orders, 'diagnoses' => $diagnoses, 'period' => $period]);
    }

    public function show(Order $order, DiagnosisPage $page): View
    {
        $this->authorizeWork($order);

        return view('teknisi.diagnosis-form', $page->build($order, $this->workflow->find($order), false));
    }

    protected function authorizeWork(Order $order): void
    {
        Gate::authorize('viewSensitiveAsTechnician', $order);
    }

    protected function showRoute(Order $order): string
    {
        return route('teknisi.diagnosis.show', $order);
    }

    protected function afterWalkInRoute(Order $order): string
    {
        // Setuju -> lanjut kerjakan di halaman pesanan; ditolak -> kembali ke antrean.
        return $order->fresh()->service_status === \App\Modules\Orders\Enums\ServiceStatus::DalamPerbaikan
            ? route('teknisi.pesanan.show', $order)
            : route('teknisi.antrean');
    }
}
