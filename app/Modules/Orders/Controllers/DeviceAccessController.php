<?php

namespace App\Modules\Orders\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Orders\Models\Order;
use App\Modules\Orders\Services\DeviceAccessVault;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Aksi "lihat" nilai akses perangkat (G1, §14.2.1; AC-50, AC-51, AC-57).
 *
 * - POST + CSRF: tidak bisa dipicu prefetch/link; nilai tidak ada di HTML awal.
 * - Respons Cache-Control: no-store.
 * - Admin cabang pesanan saja di 3.2.5 ({order} ter-scope → cabang lain 404).
 *   Teknisi dengan penugasan aktif menyusul di 3.2.7.
 * - Status terminal / sudah dikosongkan / metode tanpa rahasia → 404.
 * - Setiap lihat dicatat audit keamanan tanpa nilai (TS-3).
 */
class DeviceAccessController extends Controller
{
    public function reveal(Request $request, Order $order, DeviceAccessVault $vault): JsonResponse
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
