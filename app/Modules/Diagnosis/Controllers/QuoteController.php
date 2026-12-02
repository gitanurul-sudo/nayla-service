<?php

namespace App\Modules\Diagnosis\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Diagnosis\Models\Quote;
use App\Modules\Diagnosis\Services\QuoteWorkflow;
use App\Modules\Orders\Models\Order;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

/**
 * Penawaran & keputusan pelanggan, sisi Admin (Slice 3B). Pesanan ter-scope cabang + OrderPolicy::manage.
 * Kirim → simpan versi penawaran lalu buka WhatsApp dengan teks terisi (keputusan 2a).
 */
class QuoteController extends Controller
{
    public function __construct(private readonly QuoteWorkflow $quotes) {}

    public function send(Request $request, Order $order): RedirectResponse
    {
        Gate::authorize('manage', $order);

        $data = $request->validate([
            'total' => ['required', 'string', 'max:20'],
            'duration' => ['required', 'string', 'max:100'],
            'note' => ['nullable', 'string', 'max:500'],
            'submission_token' => ['required', 'uuid'],
        ], [
            'total.required' => 'Total biaya wajib diisi.',
            'duration.required' => 'Estimasi durasi wajib diisi.',
        ]);

        $digits = preg_replace('/\D+/', '', $data['total']);
        if ($digits === '' || strlen($digits) > 9) {
            return back()->withInput()->withErrors(['total' => 'Total biaya harus angka Rupiah yang wajar.']);
        }

        $quote = $this->quotes->send($order, (int) $digits, $data['duration'], $data['note'] ?? null, $data['submission_token'], $request->user());

        $order->loadMissing('customer:id,name,phone');

        return redirect()->away($this->quotes->whatsappUrl($order, $quote));
    }

    public function decide(Request $request, Order $order, Quote $quote): RedirectResponse
    {
        Gate::authorize('manage', $order);

        $data = $request->validate([
            'decision' => ['required', 'in:setuju,tolak'],
            'note' => ['nullable', 'string', 'max:500'],
        ]);

        $quote = $this->quotes->decide($order, $quote, $data['decision'], $data['note'] ?? null, $request->user());

        return redirect()
            ->route('admin.diagnosis.show', $order)
            ->with('status', 'Keputusan pelanggan dicatat: '.$quote->status->label().'.');
    }
}
