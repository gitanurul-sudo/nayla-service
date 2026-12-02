<?php

namespace App\Modules\Payments\Services;

use App\Modules\Orders\Enums\ServiceStatus;
use App\Modules\Orders\Events\DeviceHandedOver;
use App\Modules\Orders\Models\DeviceHandover;
use App\Modules\Orders\Models\Order;
use App\Modules\Orders\Services\StatusTransitionService;
use App\Modules\Payments\Enums\PaymentStatus;
use App\Modules\Payments\Models\Payment;
use App\Modules\Payments\Queries\Billing;
use App\Modules\Users\Models\User;
use App\Support\Audit\SecurityAudit;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Serah terima perangkat (FR-ADM-STS-11/12, FR-PUB-12; AT-12, AT-15; keputusan Slice 6 1a/2a).
 *
 * - Siap Diambil: hanya bila LUNAS (1a) → serah terima "diambil" → Selesai otomatis (2a); status
 *   terminal mengosongkan nilai akses perangkat (G1, §16.12).
 * - Dibatalkan: serah terima "dikembalikan" (tanpa syarat bayar; refund dicatat terpisah).
 * Ditempatkan di Payments karena butuh status bayar; Orders tidak boleh bergantung pada Payments.
 */
class HandoverService
{
    public const AUDIT_RECORDED = 'handover.recorded';

    public function __construct(
        private readonly Billing $billing,
        private readonly StatusTransitionService $status,
        private readonly SecurityAudit $audit,
    ) {}

    /** @param array<string, mixed> $warrantyChoices diteruskan ke modul Warranties lewat event */
    public function handOver(Order $order, string $receiverName, ?string $conditionNote, CarbonInterface $handedAt, User $admin, array $warrantyChoices = []): DeviceHandover
    {
        $receiverName = trim(preg_replace('/\s+/', ' ', $receiverName) ?? '');
        $conditionNote = $conditionNote !== null && trim($conditionNote) !== '' ? trim($conditionNote) : null;

        if ($receiverName === '') {
            throw ValidationException::withMessages(['receiver_name' => 'Nama penerima wajib diisi.']);
        }

        if ($handedAt->isAfter(now()->addMinutes(5))) {
            throw ValidationException::withMessages(['handed_at' => 'Waktu serah terima tidak boleh di masa depan.']);
        }

        return DB::transaction(function () use ($order, $receiverName, $conditionNote, $handedAt, $admin, $warrantyChoices) {
            $order = Order::query()->whereKey($order->getKey())->lockForUpdate()->firstOrFail();

            if ($order->handover()->exists()) {
                throw ValidationException::withMessages(['receiver_name' => 'Serah terima pesanan ini sudah dicatat.']);
            }

            $kind = match ($order->service_status) {
                ServiceStatus::SiapDiambil => DeviceHandover::DIAMBIL,
                ServiceStatus::Dibatalkan => DeviceHandover::DIKEMBALIKAN,
                default => throw ValidationException::withMessages(['receiver_name' => 'Serah terima hanya untuk pesanan Siap Diambil atau Dibatalkan.']),
            };

            if ($kind === DeviceHandover::DIAMBIL) {
                $summary = $this->billing->summary($order);
                if ($summary['status'] !== PaymentStatus::Lunas) {
                    throw ValidationException::withMessages(['receiver_name' => 'Belum lunas. Sisa tagihan '.Payment::rupiah((int) $summary['remaining']).' harus dibayar sebelum HP diserahkan.']);
                }
            }

            $handover = DeviceHandover::query()->create([
                'order_id' => $order->getKey(),
                'kind' => $kind,
                'receiver_name' => $receiverName,
                'condition_note' => $conditionNote,
                'handed_at' => $handedAt,
                'handed_by' => $admin->getKey(),
            ]);

            $this->audit->record(self::AUDIT_RECORDED, 'order', (int) $order->getKey(), (int) $order->branch_id, $admin);

            if ($kind === DeviceHandover::DIAMBIL) {
                // Garansi tersimpan per item saat serah terima (Slice 7B) — listener di Warranties.
                event(new DeviceHandedOver($order, $handover, $warrantyChoices));
                $this->status->transitionBySettlement($order, ServiceStatus::Selesai, $admin, "Lunas dan diserahkan ke {$receiverName}.");
            }

            return $handover;
        });
    }
}
