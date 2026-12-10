<?php

namespace App\Modules\Repairs\Queries;

use App\Modules\Diagnosis\Enums\DiagnosisStatus;
use App\Modules\Diagnosis\Models\Diagnosis;
use App\Modules\Diagnosis\Models\DiagnosisVersion;
use App\Modules\Orders\Enums\ServiceStatus;
use App\Modules\Orders\Models\Order;
use App\Modules\Users\Models\User;
use Carbon\CarbonImmutable;

/**
 * Kartu & grafik dashboard Teknisi (FR-TEK-DSH-02/05/06/07). Milik AKUN Teknisi (D8),
 * dibatasi penugasan aktif + scope cabang Order. Tanpa cache: berubah tiap klik kerja.
 */
final class TechnicianDashboardStats
{
    /** @return array{need_diagnosis: int, in_repair: int, awaiting_review: int, needs_revision: int} */
    public function cards(User $technician): array
    {
        $orders = Order::query()
            ->whereHas('activeAssignment', fn ($query) => $query->where('technician_id', $technician->getKey()))
            ->get(['id', 'service_status']);

        $diagnosis = Diagnosis::query()->whereIn('order_id', $orders->modelKeys())->get(['order_id', 'status'])
            ->mapWithKeys(fn (Diagnosis $d) => [(int) $d->order_id => $d->status]);

        $inspecting = $orders->where('service_status', ServiceStatus::DalamPemeriksaan);
        $statusOf = fn (Order $order) => $diagnosis->get((int) $order->getKey());

        return [
            // Belum dikirim ke Admin: belum ada / belum dimulai / sedang / draft.
            'need_diagnosis' => $orders->where('service_status', ServiceStatus::BaruDicatat)->count() + $inspecting->filter(fn (Order $o) => in_array($statusOf($o) ?? DiagnosisStatus::BelumDimulai,
                [DiagnosisStatus::BelumDimulai, DiagnosisStatus::SedangDiagnosis, DiagnosisStatus::DraftTersimpan], true))->count(),
            'in_repair' => $orders->where('service_status', ServiceStatus::DalamPerbaikan)->count(),
            'awaiting_review' => $inspecting->filter(fn (Order $o) => $statusOf($o) === DiagnosisStatus::MenungguReview)->count(),
            'needs_revision' => $inspecting->filter(fn (Order $o) => $statusOf($o) === DiagnosisStatus::PerluRevisi)->count(),
        ];
    }

    /**
     * Diagnosis yang dikirim akun ini per hari, Senin–Minggu minggu berjalan (FR-TEK-DSH-07).
     * Satu versi final = satu kali kirim (revisi yang dikirim ulang dihitung lagi).
     *
     * @return list<array{label: string, date: string, count: int}>
     */
    public function weeklyDiagnoses(User $technician, ?CarbonImmutable $now = null): array
    {
        $tz = (string) config('orders.number_timezone');
        $monday = ($now ?? CarbonImmutable::now($tz))->setTimezone($tz)->startOfWeek();

        $perDay = DiagnosisVersion::query()
            ->where('is_draft', false)
            ->where('source', DiagnosisVersion::SOURCE_TECHNICIAN)
            ->where('edited_by', $technician->getKey())
            ->where('updated_at', '>=', $monday->utc())
            ->where('updated_at', '<', $monday->addWeek()->utc())
            ->whereIn('diagnosis_id', Diagnosis::query()->select('id')->whereHas('order'))
            ->pluck('updated_at')
            ->countBy(fn ($at) => CarbonImmutable::parse($at)->setTimezone($tz)->toDateString());

        $labels = ['Sen', 'Sel', 'Rab', 'Kam', 'Jum', 'Sab', 'Min'];

        return array_map(function (int $i) use ($monday, $labels, $perDay) {
            $date = $monday->addDays($i)->toDateString();

            return ['label' => $labels[$i], 'date' => $date, 'count' => (int) ($perDay[$date] ?? 0)];
        }, range(0, 6));
    }
}
