<?php

namespace App\Modules\Orders\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Orders\Enums\Priority;
use App\Modules\Orders\Enums\ServiceStatus;
use App\Modules\Orders\Models\Order;
use App\Modules\Orders\Services\AssignmentService;
use App\Modules\Orders\Services\PriorityService;
use App\Modules\Orders\Services\StatusTransitionService;
use App\Modules\Users\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

/**
 * Aksi Admin pada pesanan (slice 3.2.6): penugasan, status, prioritas.
 * {order} ter-scope cabang (cabang lain → 404); OrderPolicy@manage sebagai lapis kedua.
 */
class OrderWorkflowController extends Controller
{
    public function assign(Request $request, Order $order, AssignmentService $assignments): RedirectResponse
    {
        Gate::authorize('manage', $order);

        $data = $request->validate([
            'technician_id' => ['required', 'integer'],
            'assignment_note' => ['nullable', 'string', 'max:500'],
        ], ['technician_id.required' => 'Pilih teknisi.']);

        // Cari tanpa membuka data cabang lain: kelayakan dicek AssignmentService (AC-14).
        $technician = User::query()->find($data['technician_id']);
        if ($technician === null) {
            return back()->withErrors(['technician_id' => 'Pilih akun Teknisi aktif di cabang ini.']);
        }

        $assignments->assign($order, $technician, $request->user(), $data['assignment_note'] ?? null);

        return redirect()->route('admin.pesanan.show', $order)->with('status', "Pesanan ditugaskan ke {$technician->name}.");
    }

    public function transition(Request $request, Order $order, StatusTransitionService $transitions): RedirectResponse
    {
        Gate::authorize('manage', $order);

        $data = $request->validate([
            'status' => ['required', Rule::enum(ServiceStatus::class)],
            'note' => ['nullable', 'string', 'max:1000'],
            'cancellation_fee' => ['nullable', 'string', 'max:15'],
        ]);

        // "Rp 150.000" → 150000; kosong = null (wajib hanya saat batal dari Dalam Perbaikan).
        $fee = isset($data['cancellation_fee']) ? preg_replace('/\D+/', '', $data['cancellation_fee']) : '';

        $to = ServiceStatus::from($data['status']);
        $transitions->transition($order, $to, $request->user(), $data['note'] ?? null, $fee === '' ? null : (int) $fee);

        return redirect()->route('admin.pesanan.show', $order)->with('status', "Status diubah ke {$to->label()}.");
    }

    public function priority(Request $request, Order $order, PriorityService $priorities): RedirectResponse
    {
        Gate::authorize('manage', $order);

        $data = $request->validate(['priority' => ['required', Rule::enum(Priority::class)]]);

        $to = Priority::from($data['priority']);
        $priorities->change($order, $to, $request->user());

        return redirect()->route('admin.pesanan.show', $order)->with('status', "Prioritas diubah ke {$to->label()}.");
    }
}
