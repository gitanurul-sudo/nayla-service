<?php

namespace App\Modules\Inventory\Models;

use App\Support\Branches\BelongsToBranch;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Saldo stok tersedia per cabang per sparepart (OD-06). Hanya diubah lewat
 * StockMovementService di bawah lockForUpdate; tidak pernah minus.
 */
class StockBalance extends Model
{
    use BelongsToBranch;

    protected $fillable = ['spare_part_id'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['available' => 'integer'];
    }

    /** @return BelongsTo<SparePart, $this> */
    public function sparePart(): BelongsTo
    {
        return $this->belongsTo(SparePart::class);
    }
}
