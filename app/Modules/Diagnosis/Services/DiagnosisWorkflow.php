<?php

namespace App\Modules\Diagnosis\Services;

use App\Modules\Diagnosis\Enums\DiagnosisStatus;
use App\Modules\Diagnosis\Models\Diagnosis;
use App\Modules\Diagnosis\Models\DiagnosisVersion;
use App\Modules\Orders\Enums\ServiceStatus;
use App\Modules\Orders\Models\Order;
use App\Modules\Orders\Services\AssignmentService;
use App\Modules\Orders\Services\StatusTransitionService;
use App\Modules\Users\Enums\Role;
use App\Modules\Users\Models\User;
use App\Support\Audit\SecurityAudit;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Alur diagnosis bersama (Slice 3A; G11b, §6.3.4, §16.7, OD-23; keputusan 1a–6a 2 Des 2026).
 *
 * - Hanya saat pesanan `dalam_pemeriksaan` (1a). Status pesanan TIDAK diubah di sini (D11/D14).
 * - Draft kerja bersama Admin/Teknisi ditimpa (4a); versi bernomor dibuat saat Kirim dan saat
 *   Admin mengoreksi di tahap review. Versi lama tidak pernah dihapus.
 * - Optimistic lock `lock_version`: simpan dengan versi basi → ditolak, bukan menimpa (2a).
 * - Setiap mutasi mengunci baris diagnosis (lockForUpdate) di dalam transaksi.
 * - Otorisasi aktor (penugasan aktif / Admin cabang) dicek di controller lewat OrderPolicy.
 */
class DiagnosisWorkflow
{
    public const STALE_MESSAGE = 'Diagnosis sudah diubah orang lain. Muat ulang halaman untuk melihat versi terbaru.';

    public const AUDIT_STARTED = 'diagnosis.started';

    public const AUDIT_SUBMITTED = 'diagnosis.submitted';

    public const AUDIT_CORRECTED = 'diagnosis.corrected';

    public const AUDIT_APPROVED = 'diagnosis.approved';

    public const AUDIT_REVISION = 'diagnosis.revision_requested';

    public function __construct(
        private readonly PartNeedSync $parts,
        private readonly SecurityAudit $audit,
        private readonly StatusTransitionService $statuses,
        private readonly AssignmentService $assignments,
    ) {}

    public function find(Order $order): ?Diagnosis
    {
        return Diagnosis::query()->where('order_id', $order->getKey())->first();
    }

    public function start(Order $order, User $actor): Diagnosis
    {
        if ($order->service_status !== ServiceStatus::BaruDicatat) {
            $this->assertInspecting($order);
        }

        return DB::transaction(function () use ($order, $actor) {
            // Mulai Diagnosis sekaligus memulai pemeriksaan (Baru Dicatat -> Dalam Pemeriksaan).
            if ($order->service_status === ServiceStatus::BaruDicatat) {
                // Pesanan lama tanpa teknisi: tugaskan akun teknisi cabang bila hanya satu.
                $this->assignments->assignBranchTechnician($order, $actor);
                $this->statuses->transitionByDiagnosis($order, ServiceStatus::DalamPemeriksaan, $actor, 'Diagnosis dimulai.');
            }

            $diagnosis = Diagnosis::query()->where('order_id', $order->getKey())->lockForUpdate()->first();

            if ($diagnosis !== null && $diagnosis->status !== DiagnosisStatus::BelumDimulai) {
                return $diagnosis;
            }

            $diagnosis ??= tap(new Diagnosis, fn (Diagnosis $d) => $d->forceFill(['order_id' => $order->getKey()]));
            $diagnosis->forceFill([
                'status' => DiagnosisStatus::SedangDiagnosis,
                'started_at' => now(),
                'started_by' => $actor->getKey(),
                'lock_version' => $diagnosis->lock_version + 1,
            ])->save();

            $this->newDraft($diagnosis, $actor, null);
            $this->log($order, self::AUDIT_STARTED, $actor);

            return $diagnosis;
        });
    }

    /**
     * Simpan draft bersama (manual atau otomatis).
     *
     * @param  array{findings?: ?string, recommendation?: ?string, estimated_total?: ?int, estimated_duration?: ?string, parts?: list<array{spare_part_id?: ?int, manual_name?: ?string, quantity: int}>}  $data
     */
    public function saveDraft(Order $order, array $data, int $lockVersion, User $actor): Diagnosis
    {
        $this->assertInspecting($order);

        return DB::transaction(function () use ($order, $data, $lockVersion, $actor) {
            $diagnosis = $this->lock($order, $lockVersion);

            if (! $diagnosis->status->isEditableDraft()) {
                throw ValidationException::withMessages(['diagnosis' => 'Diagnosis tidak bisa diubah pada status '.$diagnosis->status->label().'.']);
            }

            $draft = $diagnosis->draft()->first() ?? $this->newDraft($diagnosis, $actor, $diagnosis->latestVersion()->first());
            $this->fill($draft, $data, $actor);

            $diagnosis->forceFill([
                'status' => DiagnosisStatus::DraftTersimpan,
                'lock_version' => $diagnosis->lock_version + 1,
            ])->save();

            return $diagnosis;
        });
    }

    /**
     * Simpan lalu kirim ke Admin. Draft menjadi versi bernomor.
     *
     * @param  array<string, mixed>  $data
     */
    public function submit(Order $order, array $data, int $lockVersion, User $actor): Diagnosis
    {
        $this->assertInspecting($order);

        return DB::transaction(function () use ($order, $data, $lockVersion, $actor) {
            $diagnosis = $this->lock($order, $lockVersion);

            if (! $diagnosis->status->isEditableDraft()) {
                throw ValidationException::withMessages(['diagnosis' => 'Diagnosis tidak bisa dikirim pada status '.$diagnosis->status->label().'.']);
            }

            $draft = $diagnosis->draft()->first() ?? $this->newDraft($diagnosis, $actor, $diagnosis->latestVersion()->first());
            $this->fill($draft, $data, $actor);

            if (! $draft->isComplete()) {
                throw ValidationException::withMessages(['diagnosis' => 'Lengkapi temuan, tindakan/rekomendasi, estimasi biaya, dan estimasi durasi sebelum dikirim.']);
            }

            $draft->forceFill(['is_draft' => false, 'version_number' => $this->nextNumber($diagnosis)])->save();

            $diagnosis->forceFill([
                'status' => DiagnosisStatus::MenungguReview,
                'submitted_at' => now(),
                'lock_version' => $diagnosis->lock_version + 1,
            ])->save();
            $this->log($order, self::AUDIT_SUBMITTED, $actor);

            return $diagnosis;
        });
    }

    /**
     * Admin mengoreksi saat review: versi bernomor baru (4a), status tetap Menunggu Review.
     *
     * @param  array<string, mixed>  $data
     */
    public function correct(Order $order, array $data, int $lockVersion, User $admin): Diagnosis
    {
        $this->assertInspecting($order);

        return DB::transaction(function () use ($order, $data, $lockVersion, $admin) {
            $diagnosis = $this->lock($order, $lockVersion);
            $this->assertStatus($diagnosis, DiagnosisStatus::MenungguReview, 'dikoreksi');

            $version = $this->newDraft($diagnosis, $admin, $diagnosis->latestVersion()->first(), DiagnosisVersion::SOURCE_ADMIN);
            $this->fill($version, $data, $admin);

            if (! $version->isComplete()) {
                throw ValidationException::withMessages(['diagnosis' => 'Koreksi harus tetap memuat temuan, tindakan/rekomendasi, estimasi biaya, dan durasi.']);
            }

            $version->forceFill(['is_draft' => false, 'version_number' => $this->nextNumber($diagnosis)])->save();
            $diagnosis->forceFill(['lock_version' => $diagnosis->lock_version + 1])->save();
            $this->log($order, self::AUDIT_CORRECTED, $admin);

            return $diagnosis;
        });
    }

    public function approve(Order $order, int $lockVersion, User $admin): Diagnosis
    {
        $this->assertInspecting($order);

        return DB::transaction(function () use ($order, $lockVersion, $admin) {
            $diagnosis = $this->lock($order, $lockVersion);
            $this->assertStatus($diagnosis, DiagnosisStatus::MenungguReview, 'disetujui');

            $diagnosis->forceFill([
                'status' => DiagnosisStatus::Disetujui,
                'approved_at' => now(),
                'approved_by' => $admin->getKey(),
                'revision_note' => null,
                'lock_version' => $diagnosis->lock_version + 1,
            ])->save();
            $this->log($order, self::AUDIT_APPROVED, $admin);

            return $diagnosis;
        });
    }

    /** Minta revisi dari Menunggu Review, atau buka lagi yang sudah Disetujui (2a). Peran Admin dicek di controller. */
    public function requestRevision(Order $order, string $note, int $lockVersion, User $admin): Diagnosis
    {
        $this->assertInspecting($order);

        if (trim($note) === '') {
            throw ValidationException::withMessages(['note' => 'Catatan revisi wajib diisi.']);
        }

        return DB::transaction(function () use ($order, $note, $lockVersion, $admin) {
            $diagnosis = $this->lock($order, $lockVersion);

            if (! in_array($diagnosis->status, [DiagnosisStatus::MenungguReview, DiagnosisStatus::Disetujui], true)) {
                throw ValidationException::withMessages(['diagnosis' => 'Revisi hanya bisa diminta saat Menunggu Review atau setelah Disetujui.']);
            }

            $diagnosis->forceFill([
                'status' => DiagnosisStatus::PerluRevisi,
                'revision_note' => trim($note),
                'approved_at' => null,
                'approved_by' => null,
                'lock_version' => $diagnosis->lock_version + 1,
            ])->save();
            $this->log($order, self::AUDIT_REVISION, $admin);

            return $diagnosis;
        });
    }

    /** Hanya aksi + id pesanan; isi diagnosis tidak masuk audit. Simpan draft tidak dicatat. */
    private function log(Order $order, string $action, User $actor): void
    {
        $this->audit->record($action, 'order', (int) $order->getKey(), (int) $order->branch_id, $actor);
    }

    private function assertInspecting(Order $order): void
    {
        if ($order->service_status !== ServiceStatus::DalamPemeriksaan) {
            throw ValidationException::withMessages(['diagnosis' => 'Diagnosis hanya bisa dikerjakan saat pesanan berstatus Dalam Pemeriksaan.']);
        }
    }

    private function assertStatus(Diagnosis $diagnosis, DiagnosisStatus $expected, string $action): void
    {
        if ($diagnosis->status !== $expected) {
            throw ValidationException::withMessages(['diagnosis' => "Diagnosis hanya bisa {$action} saat {$expected->label()}."]);
        }
    }

    private function lock(Order $order, int $lockVersion): Diagnosis
    {
        $diagnosis = Diagnosis::query()->where('order_id', $order->getKey())->lockForUpdate()->first();

        if ($diagnosis === null || $diagnosis->status === DiagnosisStatus::BelumDimulai) {
            throw ValidationException::withMessages(['diagnosis' => 'Diagnosis belum dimulai.']);
        }

        if ($diagnosis->lock_version !== $lockVersion) {
            throw new StaleDiagnosisException(self::STALE_MESSAGE);
        }

        return $diagnosis;
    }

    private function newDraft(Diagnosis $diagnosis, User $actor, ?DiagnosisVersion $from, string $source = ''): DiagnosisVersion
    {
        $draft = new DiagnosisVersion([
            'findings' => $from?->findings,
            'recommendation' => $from?->recommendation,
            'estimated_total' => $from?->estimated_total,
            'estimated_duration' => $from?->estimated_duration,
            'edited_by' => $actor->getKey(),
            'source' => $source !== '' ? $source : $this->sourceOf($actor),
        ]);
        $draft->forceFill(['diagnosis_id' => $diagnosis->getKey(), 'is_draft' => true])->save();

        if ($from !== null) {
            $this->parts->copy($from, $draft);
        }

        return $draft;
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function fill(DiagnosisVersion $version, array $data, User $actor): void
    {
        $version->fill([
            'findings' => self::text($data['findings'] ?? null),
            'recommendation' => self::text($data['recommendation'] ?? null),
            'estimated_total' => isset($data['estimated_total']) && $data['estimated_total'] !== '' ? (int) $data['estimated_total'] : null,
            'estimated_duration' => self::text($data['estimated_duration'] ?? null),
            'edited_by' => $actor->getKey(),
        ])->save();

        $this->parts->replace($version, $data['parts'] ?? []);
    }

    private function nextNumber(Diagnosis $diagnosis): int
    {
        return (int) $diagnosis->versions()->max('version_number') + 1;
    }

    private function sourceOf(User $actor): string
    {
        return $actor->role === Role::Admin ? DiagnosisVersion::SOURCE_ADMIN : DiagnosisVersion::SOURCE_TECHNICIAN;
    }

    private static function text(mixed $value): ?string
    {
        return is_string($value) && trim($value) !== '' ? trim($value) : null;
    }
}
