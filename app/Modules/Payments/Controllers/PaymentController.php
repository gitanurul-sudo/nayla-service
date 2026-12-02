<?php

namespace App\Modules\Payments\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Orders\Models\Order;
use App\Modules\Payments\Enums\PaymentMethod;
use App\Modules\Payments\Enums\PaymentType;
use App\Modules\Payments\Models\Payment;
use App\Modules\Payments\Services\HandoverService;
use App\Modules\Payments\Services\PaymentService;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

/** Pembayaran, refund, serah terima di detail pesanan Admin (Slice 6). Khusus Admin cabang pesanan. */
class PaymentController extends Controller
{
    public function store(Request $request, Order $order, PaymentService $payments): RedirectResponse
    {
        return $this->record($request, $order, $payments, PaymentType::Pembayaran);
    }

    public function refund(Request $request, Order $order, PaymentService $payments): RedirectResponse
    {
        return $this->record($request, $order, $payments, PaymentType::Refund);
    }

    public function handover(Request $request, Order $order, HandoverService $handovers): RedirectResponse
    {
        Gate::authorize('manage', $order);

        $data = $request->validate([
            'receiver_name' => ['required', 'string', 'max:100'],
            'condition_note' => ['nullable', 'string', 'max:1000'],
            'handed_at' => ['required', 'date_format:Y-m-d\TH:i'],
            'warranty' => ['nullable', 'array', 'max:50'],
        ], ['receiver_name.required' => 'Nama penerima wajib diisi.']);

        $handover = $handovers->handOver(
            $order, $data['receiver_name'], $data['condition_note'] ?? null, self::localTime($data['handed_at']), $request->user(),
            $data['warranty'] ?? [],
        );

        return $this->back($order, $handover->kind === 'diambil'
            ? 'Serah terima tercatat. Pesanan Selesai; PIN/pola perangkat dihapus.'
            : 'Pengembalian HP tercatat.');
    }

    private function record(Request $request, Order $order, PaymentService $payments, PaymentType $type): RedirectResponse
    {
        Gate::authorize('manage', $order);

        $request->merge(['amount' => preg_replace('/\D+/', '', (string) $request->input('amount'))]);
        $data = $request->validate([
            'amount' => ['required', 'integer', 'min:1', 'max:1000000000'],
            'method' => ['required', Rule::enum(PaymentMethod::class)],
            'paid_at' => ['required', 'date_format:Y-m-d\TH:i'],
            'note' => [$type === PaymentType::Refund ? 'required' : 'nullable', 'string', 'max:'.Payment::NOTE_MAX],
            'submission_token' => ['required', 'uuid'],
        ], ['amount.required' => 'Nominal wajib diisi.', 'note.required' => 'Alasan refund wajib diisi.']);

        $payment = $payments->record(
            $order, $type, PaymentMethod::from($data['method']), (int) $data['amount'],
            self::localTime($data['paid_at']), $data['note'] ?? null, $request->user(), $data['submission_token'],
        );

        return $this->back($order, $type->label().' '.Payment::rupiah($payment->amount).' tercatat.');
    }

    /** Input datetime-local dibaca sebagai waktu toko (WIB), disimpan UTC. */
    private static function localTime(string $value): CarbonImmutable
    {
        return CarbonImmutable::createFromFormat('Y-m-d\TH:i', $value, config('orders.number_timezone'))->utc();
    }

    private function back(Order $order, string $message): RedirectResponse
    {
        return redirect()->to(route('admin.pesanan.show', $order).'#pembayaran')->with('status', $message);
    }
}
