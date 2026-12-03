<?php

namespace App\Modules\Diagnosis\Services;

use App\Modules\Diagnosis\Enums\DiagnosisStatus;
use App\Modules\Diagnosis\Enums\QuoteStatus;
use App\Modules\Diagnosis\Models\Diagnosis;
use App\Modules\Diagnosis\Models\Quote;
use App\Modules\Diagnosis\Models\QuoteDecision;
use App\Modules\Orders\Enums\ServiceStatus;
use App\Modules\Orders\Models\Order;
use App\Modules\Orders\Services\StatusTransitionService;
use App\Modules\Users\Models\User;
use App\Support\Audit\SecurityAudit;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Penawaran & keputusan pelanggan (Slice 3B; §16.5, §9.1; keputusan 1a–5a 2 Des 2026).
 *
 * - Kirim: dari diagnosis Disetujui; harga/durasi boleh diubah Admin (1a). Versi terkirim lama
 *   → diganti (4a). Kirim pertama memindah pesanan ke Menunggu Persetujuan (2a).
 * - Keputusan dicatat Admin (3a): Setuju → Dalam Perbaikan; Tolak (alasan wajib) → Dibatalkan.
 *   Keputusan selalu terikat ke satu versi penawaran.
 * - Tanpa biaya cek saat ditolak (5a).
 * - Slice 5B (§16.6; 1a/2a): kerusakan tambahan → penawaran revisi saat Dalam Perbaikan (catatan
 *   wajib) → Menunggu Persetujuan. Setuju → versi lama diganti; Tolak → lanjut sesuai versi lama.
 * Semua dalam satu transaksi dengan pesanan dikunci; token mencegah klik ganda.
 */
class QuoteWorkflow
{
    public const AUDIT_SENT = 'quote.sent';

    public const AUDIT_ACCEPTED = 'quote.accepted';

    public const AUDIT_REJECTED = 'quote.rejected';

    public function __construct(
        private readonly StatusTransitionService $status,
        private readonly SecurityAudit $audit,
    ) {}

    public function send(Order $order, int $total, string $duration, ?string $note, string $token, User $admin): Quote
    {
        return DB::transaction(function () use ($order, $total, $duration, $note, $token, $admin) {
            // Kunci dulu sebelum baca apa pun (Slice 11B; lihat PaymentService).
            $order = Order::query()->whereKey($order->getKey())->lockForUpdate()->firstOrFail();

            $existing = Quote::query()->where('submission_token', $token)->first();
            if ($existing !== null) {
                return $existing;
            }

            $revision = self::isRevision($order);

            if (! in_array($order->service_status, [ServiceStatus::DalamPemeriksaan, ServiceStatus::MenungguPersetujuan, ServiceStatus::DalamPerbaikan], true)
                || ($order->service_status === ServiceStatus::DalamPerbaikan && ! $revision)) {
                throw ValidationException::withMessages(['quote' => 'Penawaran hanya bisa dikirim saat pesanan Dalam Pemeriksaan, Menunggu Persetujuan, atau revisi saat Dalam Perbaikan.']);
            }

            // Revisi kerusakan tambahan (§16.6): pelanggan wajib tahu apa yang bertambah.
            if ($revision && ($note === null || trim($note) === '')) {
                throw ValidationException::withMessages(['note' => 'Penawaran revisi wajib menjelaskan kerusakan tambahan di catatan.']);
            }

            $diagnosis = Diagnosis::query()->where('order_id', $order->getKey())->first();
            $version = $diagnosis?->status === DiagnosisStatus::Disetujui ? $diagnosis->latestVersion()->with('partNeeds.sparePart:id,name')->first() : null;

            if ($version === null) {
                throw ValidationException::withMessages(['quote' => 'Diagnosis harus disetujui Admin sebelum penawaran dikirim.']);
            }

            Quote::query()->where('order_id', $order->getKey())->where('status', QuoteStatus::Terkirim)
                ->update(['status' => QuoteStatus::Diganti->value, 'updated_at' => now()]);

            $number = (int) Quote::query()->where('order_id', $order->getKey())->sharedLock()->max('version_number') + 1;

            $quote = new Quote;
            $quote->forceFill([
                'order_id' => $order->getKey(),
                'diagnosis_version_id' => $version->getKey(),
                'version_number' => $number,
                'status' => QuoteStatus::Terkirim,
                'total' => $total,
                'duration' => trim($duration),
                'items' => $version->partNeeds->map(fn ($need) => ['name' => $need->label(), 'quantity' => $need->quantity])->values()->all(),
                'note' => $note !== null && trim($note) !== '' ? trim($note) : null,
                'sent_by' => $admin->getKey(),
                'sent_at' => now(),
                'submission_token' => $token,
            ])->save();

            $this->audit->record(self::AUDIT_SENT, 'order', (int) $order->getKey(), (int) $order->branch_id, $admin);

            if (in_array($order->service_status, [ServiceStatus::DalamPemeriksaan, ServiceStatus::DalamPerbaikan], true)) {
                $label = $revision ? 'Penawaran revisi (kerusakan tambahan)' : 'Penawaran';
                $this->status->transitionByQuote($order, ServiceStatus::MenungguPersetujuan, $admin, "{$label} versi {$number} dikirim ({$quote->formattedTotal()}).");
            }

            return $quote;
        });
    }

    public function decide(Order $order, Quote $quote, string $decision, ?string $note, User $admin): Quote
    {
        $note = $note !== null && trim($note) !== '' ? trim($note) : null;

        if (! in_array($decision, [QuoteDecision::SETUJU, QuoteDecision::TOLAK], true)) {
            throw ValidationException::withMessages(['decision' => 'Pilih Setuju atau Tolak.']);
        }

        if ($decision === QuoteDecision::TOLAK && $note === null) {
            throw ValidationException::withMessages(['note' => 'Alasan penolakan wajib diisi.']);
        }

        return DB::transaction(function () use ($order, $quote, $decision, $note, $admin) {
            $order = Order::query()->whereKey($order->getKey())->lockForUpdate()->firstOrFail();
            $quote = Quote::query()->whereKey($quote->getKey())->where('order_id', $order->getKey())->lockForUpdate()->firstOrFail();

            if ($quote->status !== QuoteStatus::Terkirim || $order->service_status !== ServiceStatus::MenungguPersetujuan) {
                throw ValidationException::withMessages(['decision' => 'Keputusan hanya bisa dicatat untuk penawaran terbaru yang menunggu jawaban.']);
            }

            $record = new QuoteDecision;
            $record->forceFill([
                'quote_id' => $quote->getKey(),
                'decision' => $decision,
                'note' => $note,
                'recorded_by' => $admin->getKey(),
            ])->save();

            $approved = $decision === QuoteDecision::SETUJU;
            $previous = self::approvedQuote($order);
            $quote->forceFill(['status' => $approved ? QuoteStatus::Disetujui : QuoteStatus::Ditolak])->save();

            // Revisi disetujui: penawaran lama yang berlaku diganti versi baru (total terbaru = berlaku).
            if ($approved && $previous !== null) {
                $previous->forceFill(['status' => QuoteStatus::Diganti])->save();
            }

            $this->audit->record($approved ? self::AUDIT_ACCEPTED : self::AUDIT_REJECTED, 'order', (int) $order->getKey(), (int) $order->branch_id, $admin);

            $label = "penawaran versi {$quote->version_number} ({$quote->formattedTotal()})";
            [$to, $history] = match (true) {
                $approved => [ServiceStatus::DalamPerbaikan, "Pelanggan menyetujui {$label}."],
                // 2a: tambahan ditolak → lanjut sesuai penawaran yang sudah disetujui sebelumnya.
                $previous !== null => [ServiceStatus::DalamPerbaikan, "Pelanggan menolak tambahan {$label}: {$note}. Lanjut sesuai penawaran versi {$previous->version_number} ({$previous->formattedTotal()})."],
                default => [ServiceStatus::Dibatalkan, "Pelanggan menolak {$label}: {$note}"],
            };
            $this->status->transitionByQuote($order, $to, $admin, $history);

            return $quote;
        });
    }

    /** Sudah ada penawaran yang disetujui → penawaran berikutnya adalah revisi (kerusakan tambahan). */
    public static function isRevision(Order $order): bool
    {
        return self::approvedQuote($order) !== null;
    }

    private static function approvedQuote(Order $order): ?Quote
    {
        return Quote::query()->where('order_id', $order->getKey())->where('status', QuoteStatus::Disetujui)
            ->orderByDesc('version_number')->first();
    }

    /** Teks WhatsApp penawaran. Tanpa data akses perangkat atau data sensitif lain. */
    public function whatsappUrl(Order $order, Quote $quote): string
    {
        $lines = [
            'Halo Kak '.$order->customer->name.',',
            '',
            self::isRevision($order)
                ? "Saat perbaikan nota {$order->order_number} ({$order->device_brand} {$order->device_model}) kami menemukan kerusakan tambahan. Berikut penawaran revisinya:"
                : "Berikut penawaran servis Nayla Service untuk nota {$order->order_number} ({$order->device_brand} {$order->device_model}):",
        ];

        foreach ($quote->items as $item) {
            $lines[] = '- '.$item['name'].' x'.$item['quantity'];
        }

        $lines[] = '';
        $lines[] = 'Total biaya: '.$quote->formattedTotal();
        $lines[] = 'Estimasi pengerjaan: '.$quote->duration;
        if ($quote->note) {
            $lines[] = 'Catatan: '.$quote->note;
        }
        $lines[] = '';
        $lines[] = 'Mohon balas SETUJU untuk lanjut perbaikan, atau TOLAK bila tidak jadi. Terima kasih.';

        return 'https://wa.me/'.ltrim((string) $order->customer->phone, '+').'?text='.rawurlencode(implode("\n", $lines));
    }
}
