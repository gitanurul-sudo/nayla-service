<?php

namespace App\Modules\Diagnosis\Services;

use App\Modules\Diagnosis\Models\DiagnosisVersion;

/** Ganti/salin daftar kebutuhan sparepart pada satu versi diagnosis. */
class PartNeedSync
{
    /**
     * @param  list<array{spare_part_id?: ?int, manual_name?: ?string, quantity?: int}>  $rows
     */
    public function replace(DiagnosisVersion $version, array $rows): void
    {
        $version->partNeeds()->delete();

        foreach ($rows as $row) {
            $partId = isset($row['spare_part_id']) && $row['spare_part_id'] !== '' ? (int) $row['spare_part_id'] : null;
            $manual = isset($row['manual_name']) && is_string($row['manual_name']) && trim($row['manual_name']) !== '' ? trim($row['manual_name']) : null;

            if ($partId === null && $manual === null) {
                continue;
            }

            $version->partNeeds()->create([
                'spare_part_id' => $partId,
                'manual_name' => $partId === null ? $manual : null,
                'quantity' => max(1, (int) ($row['quantity'] ?? 1)),
            ]);
        }
    }

    public function copy(DiagnosisVersion $from, DiagnosisVersion $to): void
    {
        foreach ($from->partNeeds()->get() as $need) {
            $to->partNeeds()->create($need->only(['spare_part_id', 'manual_name', 'quantity']));
        }
    }
}
