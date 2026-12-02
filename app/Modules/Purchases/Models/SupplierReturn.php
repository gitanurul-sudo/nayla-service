<?php

namespace App\Modules\Purchases\Models;

use App\Modules\Inventory\Models\SparePart;
use App\Modules\Purchases\Enums\ReturnSource;
use App\Modules\Users\Models\User;
use App\Support\Branches\BelongsToBranch;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use LogicException;

/**
 * Kiriman retur ke supplier per cabang (§16.9, Slice 7A). Append-only. Sisa menunggu jawaban =
 * quantity − jumlah seluruh hasil.
 */
class SupplierReturn extends Model
{
    use BelongsToBranch;

    public const UPDATED_AT = null;

    public const REASON_MAX = 500;

    protected $fillable = ['supplier_id', 'spare_part_id', 'source', 'quantity', 'reason', 'sent_on', 'stock_movement_id', 'created_by', 'submission_token'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['source' => ReturnSource::class, 'quantity' => 'integer', 'sent_on' => 'date'];
    }

    protected static function booted(): void
    {
        static::updating(fn () => throw new LogicException('Retur supplier tidak boleh diubah.'));
        static::deleting(fn () => throw new LogicException('Retur supplier tidak boleh dihapus.'));
    }

    /** @return BelongsTo<Supplier, $this> */
    public function supplier(): BelongsTo
    {
        return $this->belongsTo(Supplier::class);
    }

    /** @return BelongsTo<SparePart, $this> */
    public function sparePart(): BelongsTo
    {
        return $this->belongsTo(SparePart::class);
    }

    /** @return HasMany<SupplierReturnOutcome, $this> */
    public function outcomes(): HasMany
    {
        return $this->hasMany(SupplierReturnOutcome::class);
    }

    /** @return BelongsTo<User, $this> */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /** Butuh outcomes_sum_quantity (withSum) atau relasi outcomes termuat. */
    public function pendingQuantity(): int
    {
        $resolved = $this->outcomes_sum_quantity ?? ($this->relationLoaded('outcomes') ? $this->outcomes->sum('quantity') : $this->outcomes()->sum('quantity'));

        return max(0, $this->quantity - (int) $resolved);
    }
}
