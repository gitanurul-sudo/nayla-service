<?php

namespace App\Modules\Inventory\Models;

use App\Support\Branches\BelongsToBranch;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Saldo stok per cabang per sparepart (OD-06): tersedia + rusak (OD-17) + harga modal terkini
 * (last_cost, DEC-28 — rahasia Admin, AT-31). Hanya diubah lewat StockMovementService di bawah
 * lockForUpdate; tidak pernah minus.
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
        return ['available' => 'integer', 'damaged' => 'integer', 'last_cost' => 'integer'];
    }

    /** @return BelongsTo<SparePart, $this> */
    public function sparePart(): BelongsTo
    {
        return $this->belongsTo(SparePart::class);
    }
}
