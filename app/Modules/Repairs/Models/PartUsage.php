<?php

namespace App\Modules\Repairs\Models;

use App\Modules\Inventory\Models\SparePart;
use App\Modules\Users\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use LogicException;

/**
 * Pemakaian sparepart di pesanan (§14.4.4; AT-13/28/29). Tidak dihapus/diubah; batal pakai
 * dicatat sebagai PartReturn yang merujuk baris ini. Hanya returned_quantity yang bertambah,
 * di bawah lockForUpdate.
 */
class PartUsage extends Model
{
    public const UPDATED_AT = null;

    protected $fillable = ['order_id', 'spare_part_id', 'quantity', 'unit_cost', 'stock_movement_id', 'batch_token', 'created_by'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['quantity' => 'integer', 'returned_quantity' => 'integer', 'unit_cost' => 'integer'];
    }

    protected static function booted(): void
    {
        static::updating(function (self $usage) {
            if (array_keys($usage->getDirty()) !== ['returned_quantity']) {
                throw new LogicException('Pemakaian sparepart tidak boleh diubah.');
            }
        });
        static::deleting(fn () => throw new LogicException('Pemakaian sparepart tidak boleh dihapus.'));
    }

    /** @return BelongsTo<SparePart, $this> */
    public function sparePart(): BelongsTo
    {
        return $this->belongsTo(SparePart::class);
    }

    /** @return BelongsTo<User, $this> */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /** @return HasMany<PartReturn, $this> */
    public function returns(): HasMany
    {
        return $this->hasMany(PartReturn::class);
    }

    public function netQuantity(): int
    {
        return $this->quantity - $this->returned_quantity;
    }
}
