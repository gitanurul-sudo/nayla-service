<?php

namespace App\Modules\Inventory\Models;

use App\Modules\Inventory\Enums\TransferStatus;
use App\Modules\Users\Models\User;
use App\Support\Branches\Branch;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use LogicException;

/**
 * Transfer stok antar cabang (Slice 9A). Data DUA cabang (from_branch_id → to_branch_id), jadi
 * tanpa BelongsToBranch; baca selalu lewat Queries/TransferBoard yang membatasi ke cabang staf.
 * from_branch_id diisi service dari konteks tepercaya dan tidak pernah berubah. Hanya kolom
 * status/penerimaan/pembatalan yang boleh berubah, dan hanya dari Dalam perjalanan.
 */
class StockTransfer extends Model
{
    public const NOTE_MAX = 500;

    private const MUTABLE = ['status', 'received_by', 'received_at', 'cancelled_by', 'cancelled_at', 'cancel_reason', 'updated_at'];

    protected $fillable = ['to_branch_id', 'note', 'batch_token', 'sent_by'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['status' => TransferStatus::class, 'received_at' => 'datetime', 'cancelled_at' => 'datetime', 'from_branch_id' => 'integer', 'to_branch_id' => 'integer'];
    }

    protected static function booted(): void
    {
        static::updating(function (self $transfer) {
            if ($transfer->getOriginal('status') !== TransferStatus::DalamPerjalanan
                || array_diff(array_keys($transfer->getDirty()), self::MUTABLE) !== []) {
                throw new LogicException('Transfer stok yang sudah selesai tidak boleh diubah.');
            }
        });
        static::deleting(fn () => throw new LogicException('Transfer stok tidak boleh dihapus.'));
    }

    /** @return HasMany<StockTransferItem, $this> */
    public function items(): HasMany
    {
        return $this->hasMany(StockTransferItem::class);
    }

    /** @return BelongsTo<Branch, $this> */
    public function fromBranch(): BelongsTo
    {
        return $this->belongsTo(Branch::class, 'from_branch_id');
    }

    /** @return BelongsTo<Branch, $this> */
    public function toBranch(): BelongsTo
    {
        return $this->belongsTo(Branch::class, 'to_branch_id');
    }

    /** @return BelongsTo<User, $this> */
    public function sender(): BelongsTo
    {
        return $this->belongsTo(User::class, 'sent_by');
    }

    /** @return BelongsTo<User, $this> */
    public function receiver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'received_by');
    }
}
