<?php

namespace App\Modules\Orders\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Orders\Enums\PhotoStage;
use App\Modules\Orders\Models\Order;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

/**
 * Detail pesanan untuk akun Teknisi, baca-saja (3.2.7; D5, G1b; AC-16, AC-17).
 *
 * - Penugasan aktif: detail + data pelanggan + foto + tombol lihat nilai akses.
 * - Penugasan berakhir: detail perangkat/keluhan/status/tanggal saja (G1b);
 *   foto, data pelanggan, dan nilai akses TIDAK dimuat sama sekali.
 * - Tidak pernah ditugaskan / cabang lain → 404.
 */
class TechnicianOrderController extends Controller
{
    public function show(Request $request, Order $order): View
    {
        Gate::authorize('viewAsTechnician', $order);

        $isActive = Gate::allows('viewSensitiveAsTechnician', $order);

        $order->load([
            'serviceCategory:id,name',
            'assignments' => fn ($query) => $query
                ->where('technician_id', $request->user()->getKey())
                ->latest('started_at')->latest('id')
                ->select(['id', 'order_id', 'started_at', 'ended_at', 'end_reason']),
        ]);

        if ($isActive) {
            $order->load([
                'customer:id,name,phone',
                'deviceAccess:id,order_id,method,cleared_at',
                'photos' => fn ($query) => $query->where('stage', PhotoStage::Penerimaan)->orderByDesc('is_initial')->orderBy('id'),
            ]);
        }

        // Nilai akses TIDAK dimuat; hanya penanda ada/tidaknya (G1, AC-50).
        $hasSecret = $isActive
            && ! $order->service_status->isTerminal()
            && $order->deviceAccess !== null
            && $order->deviceAccess->cleared_at === null
            && $order->deviceAccess()->whereNotNull('secret')->exists();

        return view('teknisi.pesanan.show', [
            'order' => $order,
            'isActive' => $isActive,
            'hasSecret' => $hasSecret,
        ]);
    }
}
