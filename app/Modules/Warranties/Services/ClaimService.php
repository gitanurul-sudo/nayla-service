<?php

namespace App\Modules\Warranties\Services;

use App\Modules\Diagnosis\Enums\DiagnosisStatus;
use App\Modules\Diagnosis\Models\Diagnosis;
use App\Modules\Diagnosis\Models\QuoteDecision;
use App\Modules\Diagnosis\Services\QuoteWorkflow;
use App\Modules\Orders\Enums\ServiceStatus;
use App\Modules\Orders\Events\OrderReceived;
use App\Modules\Orders\Models\Order;
use App\Modules\Users\Models\User;
use App\Modules\Warranties\Enums\ClaimDecision;
use App\Modules\Warranties\Models\WarrantyClaim;
use App\Modules\Warranties\Queries\CrossBranchWarranty;
use App\Modules\Warranties\Queries\WarrantyBoard;
use App\Support\Audit\SecurityAudit;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Klaim garansi (§14.3.5 DEC-23, §16.11; AT-25; keputusan 7-4a, 7-5a; OD-09).
 *
 * - Klaim = pesanan baru tertaut nota asal — boleh dari cabang lain (Slice 9B, OD-09 3a); nota klaim &
 *   biaya sparepart ada di cabang yang mengerjakan. Item yang diklaim wajib milik nota asal dan masih
 *   berlaku. Klaim ke-N per item dihitung semua cabang; klaim ke-2 dst. wajib alasan pengecualian.
 * - Valid → penawaran Rp 0 otomatis disetujui → Dalam Perbaikan; stok & modal sparepart pengganti
 *   tetap tercatat lewat alur pemakaian biasa. Tidak valid → servis berbayar biasa atau batal.
 */
class ClaimService
{
    public const AUDIT_CLAIMED = 'warranty.claimed';

    public const AUDIT_VALID = 'warranty.claim_valid';

    public const AUDIT_INVALID = 'warranty.claim_invalid';

    public function __construct(
        private readonly QuoteWorkflow $quotes,
        private readonly SecurityAudit $audit,
        private readonly CrossBranchWarranty $warranty,
    ) {}

    /** Listener OrderReceived — di dalam transaksi penerimaan pesanan. */
    public function handle(OrderReceived $event): void
    {
        $order = $event->order;
        if ($order->warranty_of_order_id === null) {
            return;
        }

        $ids = array_values(array_unique(array_map('intval', (array) ($event->warrantyClaim['items'] ?? []))));
        $reason = trim((string) ($event->warrantyClaim['exception_reason'] ?? ''));

        // Nota asal sudah divalidasi OrderIntakeService (pelanggan sama, Selesai) — boleh cabang lain.
        $items = $ids === [] ? collect() : $this->warranty->items((int) $order->warranty_of_order_id, $ids, lock: true);

        if ($ids === [] || $items->count() !== count($ids)) {
            throw ValidationException::withMessages(['warranty_claim.items' => 'Pilih item garansi dari nota asal.']);
        }

        foreach ($items as $item) {
            if (! $item->isActive()) {
                throw ValidationException::withMessages(['warranty_claim.items' => "Garansi {$item->label} sudah habis ({$item->ends_on->format('d/m/Y')})."]);
            }

            $number = WarrantyBoard::nextClaimNumber($item);
            if ($number > 1 && $reason === '') {
                throw ValidationException::withMessages(['warranty_claim.exception_reason' => "{$item->label} sudah pernah diklaim. Klaim ke-{$number} wajib alasan pengecualian (mis. kualitas barang, bukan kesalahan pemakai)."]);
            }

            $claim = new WarrantyClaim;
            $claim->forceFill([
                'claim_order_id' => $order->getKey(),
                'warranty_item_id' => $item->getKey(),
                'claim_number' => $number,
                'exception_reason' => $number > 1 ? mb_substr($reason, 0, WarrantyClaim::REASON_MAX) : null,
                'decision' => ClaimDecision::Menunggu,
                'created_by' => $event->admin->getKey(),
            ])->save();
        }

        $this->audit->record(self::AUDIT_CLAIMED, 'order', (int) $order->getKey(), (int) $order->branch_id, $event->admin);
    }

    public function decide(Order $order, ClaimDecision $decision, ?string $note, User $admin): void
    {
        $note = $note !== null && trim($note) !== '' ? trim($note) : null;

        if ($decision === ClaimDecision::Menunggu) {
            throw ValidationException::withMessages(['decision' => 'Pilih valid atau tidak valid.']);
        }

        if ($decision === ClaimDecision::TidakValid && $note === null) {
            throw ValidationException::withMessages(['decision_note' => 'Alasan klaim tidak valid wajib diisi.']);
        }

        DB::transaction(function () use ($order, $decision, $note, $admin) {
            $order = Order::query()->whereKey($order->getKey())->lockForUpdate()->firstOrFail();
            $claims = WarrantyClaim::query()->where('claim_order_id', $order->getKey())->lockForUpdate()->get();

            if ($claims->isEmpty() || $claims->contains(fn (WarrantyClaim $c) => $c->decision !== ClaimDecision::Menunggu)) {
                throw ValidationException::withMessages(['decision' => 'Klaim ini sudah diputuskan.']);
            }

            if ($decision === ClaimDecision::Valid) {
                $diagnosis = Diagnosis::query()->where('order_id', $order->getKey())->first();
                if ($order->service_status !== ServiceStatus::DalamPemeriksaan || $diagnosis?->status !== DiagnosisStatus::Disetujui) {
                    throw ValidationException::withMessages(['decision' => 'Klaim valid diputuskan setelah diagnosis teknisi disetujui (pesanan Dalam Pemeriksaan).']);
                }

                $duration = (string) ($diagnosis->latestVersion()->value('estimated_duration') ?: '-');
                $quote = $this->quotes->send($order, 0, $duration, 'Klaim garansi valid — gratis.', (string) Str::uuid(), $admin);
                $this->quotes->decide($order, $quote, QuoteDecision::SETUJU, 'Klaim garansi valid.', $admin);
            }

            foreach ($claims as $claim) {
                $claim->forceFill([
                    'decision' => $decision,
                    'decision_note' => $note,
                    'decided_by' => $admin->getKey(),
                    'decided_at' => now(),
                ])->save();
            }

            $this->audit->record($decision === ClaimDecision::Valid ? self::AUDIT_VALID : self::AUDIT_INVALID, 'order', (int) $order->getKey(), (int) $order->branch_id, $admin);
        });
    }
}
