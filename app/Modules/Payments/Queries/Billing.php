<?php

namespace App\Modules\Payments\Queries;

use App\Modules\Diagnosis\Enums\QuoteStatus;
use App\Modules\Diagnosis\Models\Quote;
use App\Modules\Orders\Enums\ServiceStatus;
use App\Modules\Orders\Models\Order;
use App\Modules\Payments\Enums\PaymentStatus;
use App\Modules\Payments\Enums\PaymentType;
use App\Modules\Payments\Models\Payment;
use Illuminate\Database\Eloquent\Builder;

/**
 * Ringkasan tagihan satu pesanan (§9.2; FR-ADM-STS-10/11). Satu-satunya sumber status bayar.
 *
 * - Total tagihan: pesanan batal → biaya tetap ditagih (0 bila tidak ada); selain itu total
 *   penawaran yang disetujui (versi berlaku). Belum ada penawaran disetujui → null (baru DP).
 * - Pembayaran bersih = pembayaran − refund.
 * Sengaja tanpa cache: dipakai untuk syarat serah terima dan berubah tiap transaksi.
 */
final class Billing
{
    /**
     * @param  Builder<Payment>|null  $payments  Query ledger (default: scope cabang staf).
     * @return array{total: ?int, paid: int, refunded: int, net: int, remaining: ?int, refundDue: int, status: PaymentStatus}
     */
    public function summary(Order $order, ?Builder $payments = null): array
    {
        $sums = ($payments ?? Payment::query())
            ->where('order_id', $order->getKey())
            ->selectRaw('coalesce(sum(case when type = ? then amount else 0 end), 0) as paid', [PaymentType::Pembayaran->value])
            ->selectRaw('coalesce(sum(case when type = ? then amount else 0 end), 0) as refunded', [PaymentType::Refund->value])
            ->first();

        $paid = (int) $sums?->getAttribute('paid');
        $refunded = (int) $sums?->getAttribute('refunded');
        $net = $paid - $refunded;
        $total = $this->total($order);

        $status = match (true) {
            $total !== null && $net >= $total => PaymentStatus::Lunas,
            $net <= 0 => PaymentStatus::Belum,
            $total === null => PaymentStatus::Dp,
            default => PaymentStatus::Sebagian,
        };

        return [
            'total' => $total,
            'paid' => $paid,
            'refunded' => $refunded,
            'net' => $net,
            'remaining' => $total === null ? null : max(0, $total - $net),
            // Lebih bayar / DP yang wajib dikembalikan (mis. batal sebelum perbaikan, DEC-24).
            'refundDue' => $total === null ? 0 : max(0, $net - $total),
            'status' => $status,
        ];
    }

    public function total(Order $order): ?int
    {
        if ($order->service_status === ServiceStatus::Dibatalkan) {
            return (int) ($order->cancellation_fee ?? 0);
        }

        $total = Quote::query()->where('order_id', $order->getKey())->where('status', QuoteStatus::Disetujui)
            ->orderByDesc('version_number')->value('total');

        return $total === null ? null : (int) $total;
    }
}
