<?php

namespace App\Modules\Warranties\Models;

use App\Modules\Orders\Models\Order;
use App\Modules\Users\Models\User;
use App\Modules\Warranties\Enums\ClaimDecision;
use App\Support\Branches\BelongsToBranch;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use LogicException;

/**
 * Item yang diklaim pada satu pesanan klaim (§14.3.5, §16.11). claim_number = klaim ke-N item itu
 * (klaim tidak valid tidak dihitung). Hanya kolom keputusan yang boleh berubah, sekali.
 */
class WarrantyClaim extends Model
{
    use BelongsToBranch;

    public const REASON_MAX = 500;

    protected $fillable = ['claim_order_id', 'warranty_item_id', 'claim_number', 'exception_reason', 'created_by'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['decision' => ClaimDecision::class, 'claim_number' => 'integer', 'decided_at' => 'datetime'];
    }

    protected static function booted(): void
    {
        static::updating(function (self $claim) {
            $allowed = ['decision', 'decision_note', 'decided_by', 'decided_at', 'updated_at'];
            if (array_diff(array_keys($claim->getDirty()), $allowed) !== [] || $claim->getOriginal('decision') !== ClaimDecision::Menunggu) {
                throw new LogicException('Klaim garansi hanya boleh diputuskan sekali.');
            }
        });
        static::deleting(fn () => throw new LogicException('Klaim garansi tidak boleh dihapus.'));
    }

    /** @return BelongsTo<WarrantyItem, $this> */
    public function item(): BelongsTo
    {
        return $this->belongsTo(WarrantyItem::class, 'warranty_item_id');
    }

    /** @return BelongsTo<Order, $this> */
    public function claimOrder(): BelongsTo
    {
        return $this->belongsTo(Order::class, 'claim_order_id');
    }

    /** @return BelongsTo<User, $this> */
    public function decider(): BelongsTo
    {
        return $this->belongsTo(User::class, 'decided_by');
    }
}
