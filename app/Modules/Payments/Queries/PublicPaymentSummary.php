<?php

namespace App\Modules\Payments\Queries;

use App\Modules\Orders\Models\Order;
use App\Modules\Payments\Enums\PaymentStatus;
use App\Modules\Payments\Models\Payment;
use App\Support\Branches\StaffBranchScope;

/**
 * Ringkasan bayar untuk halaman cek status publik (Slice 6, keputusan 5a). Pelanggan tidak login,
 * jadi scope cabang staf dilewati SECARA TERBATAS: hanya ledger pesanan yang sudah lolos
 * verifikasi PublicTracking, dibatasi branch_id cabang pemilik nota. Hanya angka ringkas
 * (status, total, dibayar, sisa) — tanpa metode, petugas, catatan.
 */
final class PublicPaymentSummary
{
    public function __construct(private readonly Billing $billing) {}

    /**
     * @return array{total: ?int, net: int, remaining: ?int, status: PaymentStatus}
     */
    public function for(Order $order): array
    {
        $summary = $this->billing->summary($order, Payment::query()
            ->withoutGlobalScope(StaffBranchScope::class)
            ->where('branch_id', $order->branch_id));

        return [
            'total' => $summary['total'],
            'net' => max(0, $summary['net']),
            'remaining' => $summary['remaining'],
            'status' => $summary['status'],
        ];
    }
}
