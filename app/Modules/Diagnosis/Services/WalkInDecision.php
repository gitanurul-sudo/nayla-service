<?php

namespace App\Modules\Diagnosis\Services;

use App\Modules\Diagnosis\Models\Quote;
use App\Modules\Diagnosis\Models\QuoteDecision;
use App\Modules\Orders\Enums\ServiceMode;
use App\Modules\Orders\Enums\ServiceStatus;
use App\Modules\Orders\Models\Order;
use App\Modules\Users\Models\User;
use App\Support\Audit\SecurityAudit;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Jalur cepat pelanggan yang menunggu di toko (mode Ditunggu): hasil diagnosis disampaikan
 * langsung, lalu jawaban pelanggan dicatat saat itu juga oleh Teknisi atau Admin.
 *
 * Satu transaksi memakai alur yang sama dengan jalur biasa: kirim diagnosis, setujui,
 * buat penawaran (estimasi biaya = total penawaran), dan catat keputusan pelanggan.
 * Setuju → Dalam Perbaikan; tolak → Dibatalkan (HP dikembalikan lewat serah terima Admin).
 * Riwayat status, versi diagnosis, penawaran, dan audit log tetap lengkap.
 */
class WalkInDecision
{
    public const AUDIT = 'diagnosis.walk_in_decided';

    public function __construct(
        private readonly DiagnosisWorkflow $diagnosis,
        private readonly QuoteWorkflow $quotes,
        private readonly SecurityAudit $audit,
    ) {}

    /**
     * @param  array<string, mixed>  $data  isi diagnosis (SaveDiagnosisRequest::diagnosisData)
     */
    public function decide(Order $order, array $data, int $lockVersion, string $decision, ?string $reason, User $actor): Quote
    {
        if ($order->service_mode !== ServiceMode::Ditunggu) {
            throw ValidationException::withMessages(['decision' => 'Jalur langsung hanya untuk pesanan dengan mode Ditunggu.']);
        }

        if ($order->service_status !== ServiceStatus::DalamPemeriksaan) {
            throw ValidationException::withMessages(['decision' => 'Keputusan langsung hanya bisa dicatat saat pesanan Dalam Pemeriksaan.']);
        }

        if (! in_array($decision, [QuoteDecision::SETUJU, QuoteDecision::TOLAK], true)) {
            throw ValidationException::withMessages(['decision' => 'Pilih pelanggan setuju atau menolak.']);
        }

        $reason = $reason !== null && trim($reason) !== '' ? trim($reason) : null;
        if ($decision === QuoteDecision::TOLAK && $reason === null) {
            throw ValidationException::withMessages(['reason' => 'Tulis alasan pelanggan menolak.']);
        }

        return DB::transaction(function () use ($order, $data, $lockVersion, $decision, $reason, $actor) {
            $diagnosis = $this->diagnosis->submit($order, $data, $lockVersion, $actor);
            $diagnosis = $this->diagnosis->approve($order->fresh(), $diagnosis->lock_version, $actor);

            $version = $diagnosis->latestVersion()->firstOrFail();
            $quote = $this->quotes->send(
                $order->fresh(),
                (int) $version->estimated_total,
                (string) $version->estimated_duration,
                'Disampaikan langsung ke pelanggan di toko.',
                (string) Str::uuid(),
                $actor,
            );

            $quote = $this->quotes->decide($order->fresh(), $quote, $decision, $reason, $actor);
            $this->audit->record(self::AUDIT, 'order', (int) $order->getKey(), (int) $order->branch_id, $actor);

            return $quote;
        });
    }
}
