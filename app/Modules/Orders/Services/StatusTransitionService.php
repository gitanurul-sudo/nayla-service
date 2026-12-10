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
 * Ubah status manual oleh Admin hanya pembatalan (alasan wajib, AC-12).
 * Semua langkah maju otomatis dari alur kerjanya masing-masing:
 * - baru_dicatat → dalam_pemeriksaan  saat teknisi/Admin menekan Mulai Diagnosis
 *   (transitionByDiagnosis; syarat penugasan aktif, AC-10)
 *
 * Slice 3B — transisi alur penawaran, HANYA lewat transitionByQuote() (dipanggil QuoteWorkflow),
 * tidak muncul di pilihan ubah status manual:
 * - dalam_pemeriksaan → menunggu_persetujuan  (penawaran dikirim, §16.5)
 * - menunggu_persetujuan → dalam_perbaikan / dibatalkan  (keputusan pelanggan, §9.1)
 *
 * Masuk status terminal, dalam transaksi yang sama: penugasan aktif ditutup (O8)
 * dan nilai akses perangkat dikosongkan + diaudit (G1, AC-53).
 */
class StatusTransitionService
{
    /** @var array<string, list<string>> */
    private const ALLOWED = [
        'baru_dicatat' => ['dibatalkan'],
        'dalam_pemeriksaan' => ['dibatalkan'],
        // Slice 6 (§16.10, 4a): batal saat perbaikan; biaya yang tetap ditagih wajib diisi Admin.
        'dalam_perbaikan' => ['dibatalkan'],
    ];

    /** @var array<string, list<string>> */
    private const DIAGNOSIS_FLOW = [
        // Mulai Diagnosis = mulai pemeriksaan; tidak ada tombol status manual lagi.
        'baru_dicatat' => ['dalam_pemeriksaan'],
    ];

    /** @var array<string, list<string>> */
    private const QUOTE_FLOW = [
        'dalam_pemeriksaan' => ['menunggu_persetujuan'],
        'menunggu_persetujuan' => ['dalam_perbaikan', 'dibatalkan'],
        // Slice 5B (1a): penawaran revisi kerusakan tambahan menghentikan perbaikan sementara.
        'dalam_perbaikan' => ['menunggu_persetujuan'],
    ];

    /** @var array<string, list<string>> */
    private const SETTLEMENT_FLOW = [
        // Slice 6 (1a/2a): Selesai otomatis saat serah terima, yang hanya boleh bila lunas.
        'siap_diambil' => ['selesai'],
    ];

    /** @var array<string, list<string>> */
    private const REPAIR_FLOW = [
        // Slice 5B (5a/4a): Admin mengubah ke Siap Diambil setelah teknisi menandai selesai.
        'dalam_perbaikan' => ['siap_diambil'],
    ];

    public function __construct(
        private readonly AssignmentService $assignments,
        private readonly DeviceAccessVault $vault,
    ) {}

    public function transition(Order $order, ServiceStatus $to, User $admin, ?string $note = null, ?int $cancellationFee = null): Order
    {
        return $this->apply($order, $to, $admin, $note, self::ALLOWED, $cancellationFee);
    }

    /** Hanya untuk Mulai Diagnosis. Dipanggil di dalam transaksi DiagnosisWorkflow::start(). */
    public function transitionByDiagnosis(Order $order, ServiceStatus $to, User $actor, ?string $note = null): Order
    {
        return $this->apply($order, $to, $actor, $note, self::DIAGNOSIS_FLOW);
    }

    /** Hanya untuk serah terima (Slice 6). Dipanggil di dalam transaksi Payments. */
    public function transitionBySettlement(Order $order, ServiceStatus $to, User $admin, ?string $note = null): Order
    {
        return $this->apply($order, $to, $admin, $note, self::SETTLEMENT_FLOW);
    }

    /** Hanya untuk alur penawaran (Slice 3B). Dipanggil di dalam transaksi QuoteWorkflow. */
    public function transitionByQuote(Order $order, ServiceStatus $to, User $admin, ?string $note = null): Order
    {
        return $this->apply($order, $to, $admin, $note, self::QUOTE_FLOW);
    }

    /** Hanya untuk alur perbaikan (Slice 5B). Dipanggil di dalam transaksi RepairWorkflow. */
    public function transitionByRepair(Order $order, ServiceStatus $to, User $admin, ?string $note = null): Order
    {
        return $this->apply($order, $to, $admin, $note, self::REPAIR_FLOW);
    }

    /**
     * @param  array<string, list<string>>  $allowed
     */
    private function apply(Order $order, ServiceStatus $to, User $admin, ?string $note, array $allowed, ?int $cancellationFee = null): Order
    {
        $note = $note !== null && trim($note) !== '' ? trim($note) : null;

        return DB::transaction(function () use ($order, $to, $admin, $note, $allowed, $cancellationFee) {
            $order = Order::query()->whereKey($order->getKey())->lockForUpdate()->firstOrFail();
            $from = $order->service_status;

            if (! in_array($to->value, $allowed[$from->value] ?? [], true)) {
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

            // §16.10 (4a): batal setelah perbaikan dimulai → Admin menentukan biaya yang tetap ditagih
            // (boleh 0, mis. sparepart terpasang permanen). Tanpa rumus otomatis.
            if ($to === ServiceStatus::Dibatalkan && $from === ServiceStatus::DalamPerbaikan) {
                if ($cancellationFee === null || $cancellationFee < 0) {
                    throw ValidationException::withMessages(['cancellation_fee' => 'Isi biaya yang tetap ditagih (boleh 0).']);
                }
                $order->forceFill(['cancellation_fee' => $cancellationFee]);
                $note .= ' (biaya tetap ditagih Rp '.number_format($cancellationFee, 0, ',', '.').')';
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

            // Siap Diambil: pekerjaan teknisi selesai → penugasan berakhir, PIN/foto tertutup untuk
            // teknisi (G1b; keputusan 5B-4a). Nilai akses baru dikosongkan saat status terminal.
            if ($to === ServiceStatus::SiapDiambil) {
                $this->assignments->endActive($order, $admin, AssignmentService::END_REPAIR_DONE);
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
