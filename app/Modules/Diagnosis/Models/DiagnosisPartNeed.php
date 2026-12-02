<?php

namespace App\Modules\Diagnosis\Models;

use App\Modules\Inventory\Models\SparePart;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Kebutuhan sparepart di diagnosis (katalog atau manual). Tidak mengurangi stok (FR-ADM-INV-04). */
class DiagnosisPartNeed extends Model
{
    protected $fillable = ['spare_part_id', 'manual_name', 'quantity'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['quantity' => 'integer'];
    }

    /** @return BelongsTo<SparePart, $this> */
    public function sparePart(): BelongsTo
    {
        return $this->belongsTo(SparePart::class);
    }

    public function label(): string
    {
        return $this->sparePart?->name ?? (string) $this->manual_name;
    }

    public function isManual(): bool
    {
        return $this->spare_part_id === null;
    }
}
