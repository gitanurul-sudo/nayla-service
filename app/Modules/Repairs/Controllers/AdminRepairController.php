<?php

namespace App\Modules\Repairs\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Orders\Models\Order;
use App\Modules\Repairs\Models\PartUsage;
use App\Modules\Repairs\Models\RepairLog;
use App\Modules\Repairs\Queries\RepairBoard;
use App\Modules\Repairs\Requests\StorePartUsageRequest;
use App\Modules\Repairs\Services\PartUsageService;
use App\Modules\Repairs\Services\RepairWorkflow;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

/**
 * Aksi perbaikan Admin (Slice 5B; keputusan 4a/5a/6a + 1a–4a): daftar perlu tindakan, pemakaian,
 * pengembalian (khusus Admin), tandai selesai, kembalikan ke teknisi, Siap Diambil.
 */
class AdminRepairController extends Controller
{
    public function index(RepairBoard $board): View
    {
        $columns = ['id', 'order_number', 'device_brand', 'device_model', 'priority', 'service_status', 'created_at'];

        return view('admin.perbaikan', [
            'awaiting' => $board->awaitingCheck()->with('activeAssignment.technician:id,name')->orderByDesc('priority')->oldest('created_at')->get($columns),
            'extraDamage' => $board->extraDamagePending()->orderByDesc('priority')->oldest('created_at')->get($columns),
        ]);
    }

    public function usage(StorePartUsageRequest $request, Order $order, PartUsageService $usages): RedirectResponse
    {
        Gate::authorize('manage', $order);

        $saved = $usages->record($order, $request->items(), $request->user(), $request->validated('batch_token'));

        return $this->back($order, 'Pemakaian '.$saved->count().' sparepart tersimpan. Stok cabang sudah dikurangi.');
    }

    public function returnPart(Request $request, Order $order, PartUsage $partUsage, PartUsageService $usages): RedirectResponse
    {
        Gate::authorize('manage', $order);
        abort_unless((int) $partUsage->order_id === (int) $order->getKey(), 404);

        $data = $request->validate([
            'quantity' => ['required', 'integer', 'min:1', 'max:1000'],
            'to_damaged' => ['required', 'boolean'],
            'reason' => ['required', 'string', 'max:500'],
            'submission_token' => ['required', 'uuid'],
        ], ['reason.required' => 'Alasan pengembalian wajib diisi.']);

        $usages->returnPart($order, $partUsage, (int) $data['quantity'], (bool) $data['to_damaged'], $data['reason'], $request->user(), $data['submission_token']);

        return $this->back($order, 'Pengembalian tercatat. Stok '.($data['to_damaged'] ? 'rusak' : 'tersedia').' cabang bertambah.');
    }

    public function complete(Request $request, Order $order, RepairWorkflow $workflow): RedirectResponse
    {
        Gate::authorize('manage', $order);
        $data = $request->validate(['note' => ['nullable', 'string', 'max:'.RepairLog::NOTE_MAX]]);

        $workflow->complete($order, $data['note'] ?? null, $request->user());

        return $this->back($order, 'Perbaikan selesai. Status: Siap Diambil.');
    }

    public function returnToTechnician(Request $request, Order $order, RepairWorkflow $workflow): RedirectResponse
    {
        Gate::authorize('manage', $order);
        $data = $request->validate(['note' => ['required', 'string', 'max:'.RepairLog::NOTE_MAX]], [
            'note.required' => 'Tulis apa yang masih perlu diperbaiki.',
        ]);

        $workflow->returnToTechnician($order, $data['note'], $request->user());

        return $this->back($order, 'Dikembalikan ke teknisi.');
    }

    public function ready(Order $order, Request $request, RepairWorkflow $workflow): RedirectResponse
    {
        Gate::authorize('manage', $order);

        $workflow->markReady($order, $request->user());

        return $this->back($order, 'Status pesanan: Siap Diambil. Penugasan teknisi berakhir. Jangan lupa publikasikan update & kabari pelanggan via WhatsApp.');
    }

    private function back(Order $order, string $message): RedirectResponse
    {
        return redirect()->to(route('admin.pesanan.show', $order).'#perbaikan')->with('status', $message);
    }
}
