<?php

namespace App\Modules\Orders\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Orders\Models\Order;
use App\Modules\Orders\Services\DeviceAccessVault;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

/**
 * Aksi "lihat" nilai akses perangkat (G1, §14.2.1; AC-50, AC-51, AC-57).
 *
 * - POST + CSRF: tidak bisa dipicu prefetch/link; nilai tidak ada di HTML awal.
 * - Respons Cache-Control: no-store.
 * - Admin cabang pesanan ({order} ter-scope → cabang lain 404) dan akun Teknisi
 *   dengan penugasan aktif (3.2.7); penugasan berakhir/tidak ada → 404.
 * - Status terminal / sudah dikosongkan / metode tanpa rahasia → 404.
 * - Setiap lihat dicatat audit keamanan tanpa nilai (TS-3).
 */
class DeviceAccessController extends Controller
{
    public function reveal(Request $request, Order $order, DeviceAccessVault $vault): JsonResponse
    {
        return $this->respond($request, $order, $vault);
    }

    /** Akun Teknisi: hanya dengan penugasan aktif pada pesanan itu (G1, D5, AR-4, G1b). */
    public function revealForTechnician(Request $request, Order $order, DeviceAccessVault $vault): JsonResponse
    {
        Gate::authorize('viewSensitiveAsTechnician', $order);

        return $this->respond($request, $order, $vault);
    }

    private function respond(Request $request, Order $order, DeviceAccessVault $vault): JsonResponse
    {
        abort_if($order->service_status->isTerminal(), 404);

        $value = $vault->revealFor($order, $request->user());
        abort_if($value === null, 404);

        return response()
            ->json(['method' => $order->deviceAccess->method->label(), 'value' => $value])
            ->header('Cache-Control', 'no-store, private')
            ->header('Pragma', 'no-cache');
    }
}
