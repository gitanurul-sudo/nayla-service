<?php

namespace App\Modules\Orders\Services;

use App\Modules\Orders\Models\Order;
use App\Modules\Orders\Models\OrderAssignment;
use App\Modules\Users\Enums\Role;
use App\Modules\Users\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Penugasan teknisi (D5, D14, AR-4; AC-13, AC-14).
 *
 * - Hanya akun Teknisi aktif di cabang yang SAMA dengan pesanan.
 * - Penugasan ulang = akhiri yang aktif + buat baru dalam SATU transaksi;
 *   ≤ 1 aktif dijamin UNIQUE(active_order_id) di DB.
 * - Prioritas tidak disentuh (D13). Pesanan terminal tidak bisa ditugaskan.
 */
class AssignmentService
{
    public const END_REASSIGNED = 'diganti';

    public const END_ORDER_CANCELLED = 'pesanan_dibatalkan';

    public const END_REPAIR_DONE = 'perbaikan_selesai';

    public function assign(Order $order, User $technician, User $admin, ?string $note = null): OrderAssignment
    {
        return DB::transaction(function () use ($order, $technician, $admin, $note) {
            $order = Order::query()->whereKey($order->getKey())->lockForUpdate()->firstOrFail();

            if ($order->service_status->isTerminal()) {
                throw ValidationException::withMessages(['technician_id' => 'Pesanan yang sudah selesai/dibatalkan tidak bisa ditugaskan.']);
            }

            $eligible = $technician->role === Role::Teknisi
                && $technician->is_active
                && (int) $technician->branch_id === (int) $order->branch_id;

            if (! $eligible) {
                throw ValidationException::withMessages(['technician_id' => 'Pilih akun Teknisi aktif di cabang ini.']);
            }

            $active = $order->activeAssignment()->lockForUpdate()->first();

            if ($active !== null && (int) $active->technician_id === (int) $technician->getKey()) {
                throw ValidationException::withMessages(['technician_id' => 'Teknisi ini sudah ditugaskan pada pesanan ini.']);
            }

            if ($active !== null) {
                $this->end($active, $admin, self::END_REASSIGNED);
            }

            return $order->assignments()->create([
                'technician_id' => $technician->getKey(),
                'assigned_by' => $admin->getKey(),
                'note' => $note,
                'started_at' => Carbon::now(),
            ]);
        });
    }

    public const AUTO_NOTE = 'Ditugaskan otomatis (akun teknisi cabang).';

    /**
     * Akun dibagi per cabang (1 akun Teknisi per toko): bila pesanan belum punya teknisi dan
     * cabangnya tepat punya SATU akun Teknisi aktif, tugaskan otomatis. Lebih dari satu → Admin memilih.
     */
    public function assignBranchTechnician(Order $order, User $by): ?OrderAssignment
    {
        if ($order->service_status->isTerminal() || $order->activeAssignment()->exists()) {
            return null;
        }

        $technicians = User::query()
            ->where('role', Role::Teknisi)
            ->where('is_active', true)
            ->where('branch_id', $order->branch_id)
            ->limit(2)
            ->get();

        return $technicians->count() === 1 ? $this->assign($order, $technicians->first(), $by, self::AUTO_NOTE) : null;
    }

    /** Dipanggil di dalam transaksi pemanggil (mis. pembatalan, O8). */
    public function endActive(Order $order, User $admin, string $reason): void
    {
        $active = $order->activeAssignment()->lockForUpdate()->first();

        if ($active !== null) {
            $this->end($active, $admin, $reason);
        }
    }

    private function end(OrderAssignment $assignment, User $admin, string $reason): void
    {
        $assignment->forceFill([
            'ended_at' => Carbon::now(),
            'ended_by' => $admin->getKey(),
            'end_reason' => $reason,
        ])->save();
    }
}
