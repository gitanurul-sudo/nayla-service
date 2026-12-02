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

        return $this->compose($this->total($order), (int) $sums?->getAttribute('paid'), (int) $sums?->getAttribute('refunded'));
    }

    /**
     * Versi batch untuk daftar (dashboard, pelanggan): 2 query untuk N pesanan, bukan 2N.
     *
     * @param  iterable<Order>  $orders
     * @return array<int, array{total: ?int, paid: int, refunded: int, net: int, remaining: ?int, refundDue: int, status: PaymentStatus}>
     */
    public function summaries(iterable $orders): array
    {
        $orders = collect($orders)->keyBy(fn (Order $order) => (int) $order->getKey());
        if ($orders->isEmpty()) {
            return [];
        }

        $ids = $orders->keys()->all();
        // Urut versi naik → pluck menyimpan versi berlaku (terakhir) per pesanan.
        $quoted = Quote::query()->whereIn('order_id', $ids)->where('status', QuoteStatus::Disetujui)
            ->orderBy('version_number')->pluck('total', 'order_id');
        $sums = Payment::query()->whereIn('order_id', $ids)->groupBy('order_id')
            ->select('order_id')
            ->selectRaw('coalesce(sum(case when type = ? then amount else 0 end), 0) as paid', [PaymentType::Pembayaran->value])
            ->selectRaw('coalesce(sum(case when type = ? then amount else 0 end), 0) as refunded', [PaymentType::Refund->value])
            ->get()->keyBy('order_id');

        return $orders->map(function (Order $order, int $id) use ($quoted, $sums) {
            $total = $order->service_status === ServiceStatus::Dibatalkan
                ? (int) ($order->cancellation_fee ?? 0)
                : (isset($quoted[$id]) ? (int) $quoted[$id] : null);

            return $this->compose($total, (int) $sums->get($id)?->getAttribute('paid'), (int) $sums->get($id)?->getAttribute('refunded'));
        })->all();
    }

    /**
     * @return array{total: ?int, paid: int, refunded: int, net: int, remaining: ?int, refundDue: int, status: PaymentStatus}
     */
    private function compose(?int $total, int $paid, int $refunded): array
    {
        $net = $paid - $refunded;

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
