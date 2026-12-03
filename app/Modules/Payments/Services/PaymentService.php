<?php

namespace App\Modules\Payments\Services;

use App\Modules\Orders\Enums\ServiceStatus;
use App\Modules\Orders\Models\Order;
use App\Modules\Payments\Enums\PaymentMethod;
use App\Modules\Payments\Enums\PaymentType;
use App\Modules\Payments\Models\Payment;
use App\Modules\Payments\Queries\Billing;
use App\Modules\Users\Models\User;
use App\Support\Audit\SecurityAudit;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Catat pembayaran / refund (§9.1, §9.2, §14.3.6; AT-14; keputusan Slice 6 3a).
 *
 * - Pesanan dikunci; submission_token mencegah klik ganda.
 * - Pembayaran tidak boleh melebihi sisa tagihan bila total sudah diketahui; DP sebelum
 *   penawaran disetujui boleh. Pesanan Selesai tidak menerima pembayaran baru.
 * - Refund = transaksi terpisah, alasan wajib, ≤ pembayaran bersih.
 * - paid_at = waktu uang diterima/dikembalikan (boleh mundur, tidak di masa depan).
 */
class PaymentService
{
    public const AUDIT_RECORDED = 'payment.recorded';

    public const AUDIT_REFUNDED = 'payment.refunded';

    public function __construct(
        private readonly Billing $billing,
        private readonly SecurityAudit $audit,
    ) {}

    public function record(Order $order, PaymentType $type, PaymentMethod $method, int $amount, CarbonInterface $paidAt, ?string $note, User $admin, string $token): Payment
    {
        $note = $note !== null && trim($note) !== '' ? trim($note) : null;

        if ($amount < 1) {
            throw ValidationException::withMessages(['amount' => 'Nominal minimal Rp 1.']);
        }

        if ($type === PaymentType::Refund && $note === null) {
            throw ValidationException::withMessages(['note' => 'Alasan refund wajib diisi.']);
        }

        if ($paidAt->isAfter(now()->addMinutes(5))) {
            throw ValidationException::withMessages(['paid_at' => 'Waktu diterima tidak boleh di masa depan.']);
        }

        return DB::transaction(function () use ($order, $type, $method, $amount, $paidAt, $note, $admin, $token) {
            // Kunci DULU sebelum baca apa pun (Slice 11B): di MySQL REPEATABLE READ, baca biasa pertama
            // membuat snapshot; bila terjadi sebelum kunci, pembayaran proses lain tidak terlihat.
            $order = Order::query()->whereKey($order->getKey())->lockForUpdate()->firstOrFail();

            $existing = Payment::query()->where('submission_token', $token)->first();
            if ($existing !== null) {
                return $existing;
            }

            // Baca terkunci = selalu data ter-commit terbaru, aman walau dipanggil di transaksi luar.
            $summary = $this->billing->summary($order, Payment::query()->sharedLock());

            if ($type === PaymentType::Pembayaran) {
                if ($order->service_status === ServiceStatus::Selesai) {
                    throw ValidationException::withMessages(['amount' => 'Pesanan sudah Selesai dan lunas.']);
                }

                if ($summary['remaining'] !== null && $amount > $summary['remaining']) {
                    throw ValidationException::withMessages(['amount' => 'Melebihi sisa tagihan '.Payment::rupiah($summary['remaining']).'.']);
                }
            } elseif ($amount > $summary['net']) {
                throw ValidationException::withMessages(['amount' => 'Refund melebihi pembayaran bersih '.Payment::rupiah(max(0, $summary['net'])).'.']);
            }

            $payment = Payment::query()->create([
                'order_id' => $order->getKey(),
                'type' => $type,
                'method' => $method,
                'amount' => $amount,
                'paid_at' => $paidAt,
                'note' => $note,
                'recorded_by' => $admin->getKey(),
                'submission_token' => $token,
            ]);

            $this->audit->record(
                $type === PaymentType::Pembayaran ? self::AUDIT_RECORDED : self::AUDIT_REFUNDED,
                'order', (int) $order->getKey(), (int) $order->branch_id, $admin,
            );

            return $payment;
        });
    }
}
