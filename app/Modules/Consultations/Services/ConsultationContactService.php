<?php

namespace App\Modules\Consultations\Services;

use App\Modules\Consultations\Enums\ConsultationStatus;
use App\Modules\Consultations\Models\Consultation;
use App\Modules\Users\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Klik "Hubungi via WhatsApp" (CONSULT-01, OD-19).
 *
 * - Setiap klik = satu baris riwayat upaya kontak (waktu + Admin).
 * - Klik pertama: status → Sudah Dihubungi + first_contacted_at/by.
 * - Status tidak pernah kembali ke Belum Dihubungi.
 * - lockForUpdate: dua Admin klik bersamaan tidak menimpa "kontak pertama".
 */
class ConsultationContactService
{
    public function record(Consultation $consultation, User $admin): Consultation
    {
        return DB::transaction(function () use ($consultation, $admin) {
            $locked = Consultation::query()->whereKey($consultation->getKey())->lockForUpdate()->firstOrFail();

            $locked->contactAttempts()->create(['contacted_by' => $admin->getKey()]);

            if ($locked->status === ConsultationStatus::BelumDihubungi) {
                $locked->forceFill([
                    'status' => ConsultationStatus::SudahDihubungi,
                    'first_contacted_at' => now(),
                    'first_contacted_by' => $admin->getKey(),
                ])->save();
            }

            return $locked;
        });
    }
}
