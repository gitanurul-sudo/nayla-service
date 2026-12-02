<?php

namespace App\Modules\Consultations\Models;

use App\Support\Branches\BelongsToBranch;
use Illuminate\Database\Eloquent\Model;

/** Urutan kode konsultasi per cabang per periode (OD-19). */
class ConsultationNumberSequence extends Model
{
    use BelongsToBranch;

    protected $fillable = ['period'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['last_number' => 'integer'];
    }
}
