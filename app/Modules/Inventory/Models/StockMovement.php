<?php

namespace App\Modules\Inventory\Models;

use App\Modules\Inventory\Enums\StockMovementType;
use App\Modules\Users\Models\User;
use App\Support\Branches\BelongsToBranch;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use LogicException;

/** Ledger mutasi stok per cabang (§14.4.6). Append-only: tanpa update/delete. */
class StockMovement extends Model
{
    use BelongsToBranch;

    public const UPDATED_AT = null;

    protected $fillable = ['spare_part_id', 'type', 'quantity', 'balance_after', 'reason', 'created_by', 'submission_token'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['type' => StockMovementType::class, 'quantity' => 'integer', 'balance_after' => 'integer'];
    }

    protected static function booted(): void
    {
        static::updating(fn () => throw new LogicException('Mutasi stok tidak boleh diubah.'));
        static::deleting(fn () => throw new LogicException('Mutasi stok tidak boleh dihapus.'));
    }

    /** @return BelongsTo<User, $this> */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}
