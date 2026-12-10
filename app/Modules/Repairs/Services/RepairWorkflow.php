<?php

namespace App\Modules\Repairs\Services;

use App\Modules\Orders\Enums\ServiceStatus;
use App\Modules\Orders\Models\Order;
use App\Modules\Orders\Services\StatusTransitionService;
use App\Modules\Repairs\Models\Repair;
use App\Modules\Repairs\Models\RepairLog;
use App\Modules\Users\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Alur perbaikan teknis (OD-29; §16.6; FR-TEK-DSH-03/08; keputusan 5a/6a + 5B-4a).
 *
 * - Teknisi (atau Admin) menandai Perbaikan Selesai saat Dalam Perbaikan → pesanan langsung
 *   Siap Diambil (keputusan 10 Des 2026: tanpa cek Admin; penugasan berakhir).
 * - markReady()/returnToTechnician() tetap ada untuk pesanan lama yang sudah "Menunggu cek Admin".
 * - Kerusakan tambahan: teknisi melapor; Admin mengirim penawaran revisi (QuoteWorkflow).
 * Semua dengan pesanan dikunci; jejak di repair_logs (append-only).
 */
class RepairWorkflow
{
    public function __construct(private readonly StatusTransitionService $status) {}

    public function complete(Order $order, ?string $note, User $actor): Repair
    {
        return DB::transaction(function () use ($order, $note, $actor) {
            $order = $this->lock($order);
            $this->requireRepairing($order);
            $repair = $this->repairOf($order);

            if ($repair->isDone()) {
                throw ValidationException::withMessages(['repair' => 'Perbaikan sudah ditandai selesai dan menunggu cek Admin.']);
            }

            $repair->forceFill(['technical_done_at' => now(), 'technical_done_by' => $actor->getKey()])->save();
            $this->log($order, RepairLog::SELESAI, $note, $actor);

            // Langsung Siap Diambil, tidak menunggu cek Admin.
            $this->log($order, RepairLog::SIAP_DIAMBIL, null, $actor);
            $this->status->transitionByRepair($order, ServiceStatus::SiapDiambil, $actor, 'Perbaikan selesai.');

            return $repair;
        });
    }

    public function returnToTechnician(Order $order, string $note, User $admin): Repair
    {
        if (trim($note) === '') {
            throw ValidationException::withMessages(['note' => 'Tulis apa yang masih perlu diperbaiki.']);
        }

        return DB::transaction(function () use ($order, $note, $admin) {
            $order = $this->lock($order);
            $this->requireRepairing($order);
            $repair = $this->repairOf($order);

            if (! $repair->isDone()) {
                throw ValidationException::withMessages(['repair' => 'Perbaikan belum ditandai selesai oleh teknisi.']);
            }

            $repair->forceFill(['technical_done_at' => null, 'technical_done_by' => null])->save();
            $this->log($order, RepairLog::DIKEMBALIKAN, $note, $admin);

            return $repair;
        });
    }

    public function markReady(Order $order, User $admin): Order
    {
        return DB::transaction(function () use ($order, $admin) {
            $order = $this->lock($order);
            $this->requireRepairing($order);

            if (! $this->repairOf($order)->isDone()) {
                throw ValidationException::withMessages(['repair' => 'Teknisi belum menandai perbaikan selesai.']);
            }

            $this->log($order, RepairLog::SIAP_DIAMBIL, null, $admin);

            return $this->status->transitionByRepair($order, ServiceStatus::SiapDiambil, $admin, 'Perbaikan selesai dicek Admin.');
        });
    }

    public function reportExtraDamage(Order $order, string $note, User $actor): RepairLog
    {
        if (trim($note) === '') {
            throw ValidationException::withMessages(['note' => 'Jelaskan kerusakan tambahan yang ditemukan.']);
        }

        return DB::transaction(function () use ($order, $note, $actor) {
            $order = $this->lock($order);
            $this->requireRepairing($order);

            if ($this->repairOf($order)->isDone()) {
                throw ValidationException::withMessages(['note' => 'Perbaikan sudah ditandai selesai. Minta Admin mengembalikan dulu bila ada kerusakan tambahan.']);
            }

            return $this->log($order, RepairLog::KERUSAKAN_TAMBAHAN, $note, $actor);
        });
    }

    private function lock(Order $order): Order
    {
        return Order::query()->whereKey($order->getKey())->lockForUpdate()->firstOrFail();
    }

    private function requireRepairing(Order $order): void
    {
        if ($order->service_status !== ServiceStatus::DalamPerbaikan) {
            throw ValidationException::withMessages(['repair' => 'Hanya bisa saat pesanan Dalam Perbaikan.']);
        }
    }

    /**
     * Tanda selesai hanya berlaku untuk putaran perbaikan saat ini: bila pesanan sempat keluar
     * (mis. penawaran revisi) lalu kembali Dalam Perbaikan, tanda lama dihapus.
     */
    private function repairOf(Order $order): Repair
    {
        $repair = Repair::query()->firstOrCreate(['order_id' => $order->getKey()]);

        if ($repair->isDone()) {
            $since = $order->statusHistories()->where('to_status', ServiceStatus::DalamPerbaikan->value)->max('created_at');

            if ($since !== null && $repair->technical_done_at->lt($since)) {
                $repair->forceFill(['technical_done_at' => null, 'technical_done_by' => null])->save();
            }
        }

        return $repair;
    }

    private function log(Order $order, string $type, ?string $note, User $actor): RepairLog
    {
        $note = $note !== null && trim($note) !== '' ? mb_substr(trim($note), 0, RepairLog::NOTE_MAX) : null;

        return RepairLog::query()->create(['order_id' => $order->getKey(), 'type' => $type, 'note' => $note, 'created_by' => $actor->getKey()]);
    }
}
