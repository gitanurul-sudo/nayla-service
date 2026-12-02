<?php

namespace App\Modules\Purchases\Models;

use App\Modules\Inventory\Models\SparePart;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use LogicException;

/**
 * Baris pembelian. unit_cost = snapshot harga modal saat beli (tidak berubah, AT-27).
 * Cabang mengikuti pembelian induknya (selalu dibaca lewat Purchase yang ber-scope cabang).
 */
class PurchaseItem extends Model
{
    public $timestamps = false;

    protected $fillable = ['spare_part_id', 'quantity', 'unit_cost', 'stock_movement_id'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['quantity' => 'integer', 'unit_cost' => 'integer'];
    }

    protected static function booted(): void
    {
        static::updating(fn () => throw new LogicException('Baris pembelian tidak boleh diubah.'));
        static::deleting(fn () => throw new LogicException('Baris pembelian tidak boleh dihapus.'));
    }

    /** @return BelongsTo<SparePart, $this> */
    public function sparePart(): BelongsTo
    {
        return $this->belongsTo(SparePart::class);
    }

    public function subtotal(): int
    {
        return $this->quantity * $this->unit_cost;
    }
}
