<?php

namespace App\Modules\Inventory\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use LogicException;

/**
 * Item transfer stok (Slice 9A). Ikut cabang induk. Hanya rujukan mutasi terima/batal yang boleh
 * diisi (sekali); jumlah dan harga modal tidak berubah.
 */
class StockTransferItem extends Model
{
    public $timestamps = false;

    protected $fillable = ['spare_part_id', 'quantity', 'unit_cost', 'send_movement_id'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['quantity' => 'integer', 'unit_cost' => 'integer'];
    }

    protected static function booted(): void
    {
        static::updating(function (self $item) {
            foreach (array_keys($item->getDirty()) as $column) {
                if (! in_array($column, ['receive_movement_id', 'cancel_movement_id'], true) || $item->getOriginal($column) !== null) {
                    throw new LogicException('Item transfer stok tidak boleh diubah.');
                }
            }
        });
        static::deleting(fn () => throw new LogicException('Item transfer stok tidak boleh dihapus.'));
    }

    /** @return BelongsTo<StockTransfer, $this> */
    public function transfer(): BelongsTo
    {
        return $this->belongsTo(StockTransfer::class, 'stock_transfer_id');
    }

    /** @return BelongsTo<SparePart, $this> */
    public function sparePart(): BelongsTo
    {
        return $this->belongsTo(SparePart::class);
    }
}
