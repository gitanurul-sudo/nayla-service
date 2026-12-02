<?php

namespace App\Modules\Orders\Services;

use App\Modules\Orders\Enums\ServiceStatus;
use App\Modules\Orders\Models\Order;
use App\Modules\Users\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Satu-satunya jalur ubah status pesanan (spec §2.2; D11, D14, G11a, O8, G1).
 *
 * Transisi yang dibuka di Fase 3.2 saja:
 * - baru_dicatat → dalam_pemeriksaan  (syarat: penugasan aktif, AC-10)
 * - baru_dicatat / dalam_pemeriksaan → dibatalkan  (alasan wajib, AC-12)
 * Transisi lain milik slice berikutnya → ditolak (AC-11).
 *
 * Masuk status terminal, dalam transaksi yang sama: penugasan aktif ditutup (O8)
 * dan nilai akses perangkat dikosongkan + diaudit (G1, AC-53).
 */
class StatusTransitionService
{
    /** @var array<string, list<string>> */
    private const ALLOWED = [
        'baru_dicatat' => ['dalam_pemeriksaan', 'dibatalkan'],
        'dalam_pemeriksaan' => ['dibatalkan'],
    ];

    public function __construct(
        private readonly AssignmentService $assignments,
        private readonly DeviceAccessVault $vault,
    ) {}

    public function transition(Order $order, ServiceStatus $to, User $admin, ?string $note = null): Order
    {
        $note = $note !== null && trim($note) !== '' ? trim($note) : null;

        return DB::transaction(function () use ($order, $to, $admin, $note) {
            $order = Order::query()->whereKey($order->getKey())->lockForUpdate()->firstOrFail();
            $from = $order->service_status;

            if (! in_array($to->value, self::ALLOWED[$from->value] ?? [], true)) {
                throw ValidationException::withMessages([
                    'status' => "Perubahan status {$from->label()} → {$to->label()} belum tersedia di tahap ini.",
                ]);
            }

            if ($to === ServiceStatus::DalamPemeriksaan && ! $order->activeAssignment()->exists()) {
                throw ValidationException::withMessages(['status' => 'Tugaskan teknisi terlebih dahulu sebelum mulai pemeriksaan.']);
            }

            if ($to === ServiceStatus::Dibatalkan && $note === null) {
                throw ValidationException::withMessages(['note' => 'Alasan pembatalan wajib diisi.']);
            }

            $order->forceFill(['service_status' => $to])->save();

            $order->statusHistories()->create([
                'from_status' => $from,
                'to_status' => $to,
                'changed_by' => $admin->getKey(),
                'note' => $note,
            ]);

            if ($to->isTerminal()) {
                $this->assignments->endActive($order, $admin, AssignmentService::END_ORDER_CANCELLED);
                $this->vault->clearFor($order, $admin);
            }

            return $order;
        });
    }

    /**
     * @return list<ServiceStatus>
     */
    public static function nextStatuses(ServiceStatus $from): array
    {
        return array_map(fn ($value) => ServiceStatus::from($value), self::ALLOWED[$from->value] ?? []);
    }
}
