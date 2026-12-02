<?php

namespace App\Modules\Diagnosis\Queries;

use App\Modules\Diagnosis\Enums\DiagnosisStatus;
use App\Modules\Diagnosis\Models\Diagnosis;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;

/**
 * Antrean review diagnosis Admin. Cabang dibatasi lewat whereHas('order'): scope cabang Order
 * ikut berlaku di subquery. Tidak di-cache (dipolling tiap 60 detik, keputusan 3b).
 */
class DiagnosisReviewQueue
{
    public function count(): int
    {
        return $this->base()->count();
    }

    public function paginate(): LengthAwarePaginator
    {
        return $this->base()
            ->with(['order:id,branch_id,order_number,device_brand,device_model,priority', 'latestVersion.editor:id,name'])
            ->orderBy('submitted_at')
            ->paginate(20);
    }

    /** @return Builder<Diagnosis> */
    private function base(): Builder
    {
        return Diagnosis::query()
            ->where('status', DiagnosisStatus::MenungguReview)
            ->whereHas('order');
    }
}
