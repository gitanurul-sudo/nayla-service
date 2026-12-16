<?php

namespace App\Modules\Reports\Queries;

use App\Modules\Orders\Enums\ServiceStatus;
use App\Modules\Orders\Models\Order;
use App\Modules\Orders\Models\OrderStatusHistory;
use App\Modules\Payments\Enums\PaymentType;
use App\Modules\Payments\Models\Payment;
use App\Modules\Reports\Support\ReportPeriod;

/**
 * Angka dashboard Admin (FR-ADM-DSH-02..04, §14.2.3). Semua lewat model ber-scope cabang.
 *
 * - Pesanan Masuk & Selesai = KEJADIAN dalam periode (created_at / riwayat ke Selesai).
 * - Empat status proses = SNAPSHOT posisi pada akhir periode, dihitung dari riwayat
 *   status (AT-17), bukan status sekarang — jadi periode lampau tidak ikut berubah.
 * - Pemasukan kas per tanggal bayar, DP ikut dihitung; bruto vs bersih setelah refund.
 *
 * Sengaja tanpa cache: pembayaran boleh dicatat mundur (paid_at lampau) sehingga periode
 * lampau pun bisa berubah; query memakai index (branch_id, paid_at), (branch_id, created_at),
 * dan (to_status, created_at) pada riwayat.
 */
final class DashboardStats
{
    public const SNAPSHOT_STATUSES = [
        ServiceStatus::DalamPemeriksaan,
        ServiceStatus::MenungguPersetujuan,
        ServiceStatus::DalamPerbaikan,
        ServiceStatus::SiapDiambil,
    ];

    /** @return array{received: int, completed: int, cancelled: int, snapshot: array<string, int>} */
    public function statusCards(ReportPeriod $period): array
    {
        return [
            'received' => Order::query()->where('created_at', '>=', $period->start())->where('created_at', '<', $period->end())->count(),
            'completed' => $this->completed($period),
            'cancelled' => $this->cancelled($period),
            'snapshot' => $this->snapshot($period),
        ];
    }

    public function completed(ReportPeriod $period): int
    {
        return $this->reached(ServiceStatus::Selesai, $period);
    }

    /** Pesanan yang dibatalkan dalam periode (kejadian, sama seperti Selesai). */
    public function cancelled(ReportPeriod $period): int
    {
        return $this->reached(ServiceStatus::Dibatalkan, $period);
    }

    private function reached(ServiceStatus $status, ReportPeriod $period): int
    {
        return OrderStatusHistory::query()
            ->where('to_status', $status)
            ->where('created_at', '>=', $period->start())
            ->where('created_at', '<', $period->end())
            ->whereHas('order')
            ->distinct()
            ->count('order_id');
    }

    /**
     * Jumlah pesanan per status proses pada akhir periode (entri riwayat terakhir sebelum batas).
     *
     * @return array<string, int>
     */
    public function snapshot(ReportPeriod $period): array
    {
        $latestPerOrder = OrderStatusHistory::query()->selectRaw('max(id)')
            ->where('created_at', '<', $period->snapshotAt())->groupBy('order_id');

        $rows = OrderStatusHistory::query()
            ->whereIn('id', $latestPerOrder)
            ->whereIn('to_status', self::SNAPSHOT_STATUSES)
            ->whereHas('order')
            ->groupBy('to_status')
            ->selectRaw('to_status, count(*) as total')
            ->get();

        $counts = array_fill_keys(array_map(fn (ServiceStatus $s) => $s->value, self::SNAPSHOT_STATUSES), 0);
        foreach ($rows as $row) {
            $counts[(string) $row->getRawOriginal('to_status')] = (int) $row->getAttribute('total');
        }

        return $counts;
    }

    /** @return array{gross: int, refund: int, net: int, count: int} */
    public function cashIncome(ReportPeriod $period): array
    {
        $row = Payment::query()
            ->where('paid_at', '>=', $period->start())
            ->where('paid_at', '<', $period->end())
            ->selectRaw('coalesce(sum(case when type = ? then amount else 0 end), 0) as gross', [PaymentType::Pembayaran->value])
            ->selectRaw('coalesce(sum(case when type = ? then amount else 0 end), 0) as refund', [PaymentType::Refund->value])
            ->selectRaw('coalesce(sum(case when type = ? then 1 else 0 end), 0) as payments', [PaymentType::Pembayaran->value])
            ->first();

        $gross = (int) $row?->getAttribute('gross');
        $refund = (int) $row?->getAttribute('refund');

        return ['gross' => $gross, 'refund' => $refund, 'net' => $gross - $refund, 'count' => (int) $row?->getAttribute('payments')];
    }
}
