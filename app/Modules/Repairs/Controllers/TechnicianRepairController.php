<?php

namespace App\Modules\Repairs\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Orders\Models\Order;
use App\Modules\Repairs\Models\RepairLog;
use App\Modules\Repairs\Requests\StorePartUsageRequest;
use App\Modules\Repairs\Services\PartUsageService;
use App\Modules\Repairs\Services\RepairWorkflow;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

/**
 * Aksi perbaikan akun Teknisi (Slice 5B): hanya penugasan AKTIF (viewSensitiveAsTechnician);
 * selain itu 404. Pemakaian, Perbaikan Selesai, lapor kerusakan tambahan.
 */
class TechnicianRepairController extends Controller
{
    public function usage(StorePartUsageRequest $request, Order $order, PartUsageService $usages): RedirectResponse
    {
        Gate::authorize('viewSensitiveAsTechnician', $order);

        $saved = $usages->record($order, $request->items(), $request->user(), $request->validated('batch_token'));

        return $this->back($order, 'Pemakaian '.$saved->count().' sparepart tersimpan. Stok cabang sudah dikurangi.');
    }

    public function complete(Request $request, Order $order, RepairWorkflow $workflow): RedirectResponse
    {
        Gate::authorize('viewSensitiveAsTechnician', $order);
        $data = $request->validate(['note' => ['nullable', 'string', 'max:'.RepairLog::NOTE_MAX]]);

        $workflow->complete($order, $data['note'] ?? null, $request->user());

        // Penugasan berakhir saat Siap Diambil → kembali ke antrean.
        return redirect()->route('teknisi.antrean')->with('status', "Perbaikan {$order->order_number} selesai. Status: Siap Diambil.");
    }

    public function extraDamage(Request $request, Order $order, RepairWorkflow $workflow): RedirectResponse
    {
        Gate::authorize('viewSensitiveAsTechnician', $order);
        $data = $request->validate(['note' => ['required', 'string', 'max:'.RepairLog::NOTE_MAX]], [
            'note.required' => 'Jelaskan kerusakan tambahan yang ditemukan.',
        ]);

        $workflow->reportExtraDamage($order, $data['note'], $request->user());

        return $this->back($order, 'Laporan kerusakan tambahan terkirim ke Admin. Tunggu penawaran revisi disetujui pelanggan sebelum mengerjakan tambahan.');
    }

    private function back(Order $order, string $message): RedirectResponse
    {
        return redirect()->to(route('teknisi.pesanan.show', $order).'#perbaikan')->with('status', $message);
    }
}
