<?php

namespace App\Modules\Repairs\Models;

use App\Modules\Users\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use LogicException;

/** Pengembalian sparepart batal pakai, merujuk pemakaian awal (AT-32; keputusan 4a). Append-only. */
class PartReturn extends Model
{
    public const UPDATED_AT = null;

    protected $fillable = ['part_usage_id', 'quantity', 'to_damaged', 'reason', 'stock_movement_id', 'submission_token', 'created_by'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['quantity' => 'integer', 'to_damaged' => 'boolean'];
    }

    protected static function booted(): void
    {
        static::updating(fn () => throw new LogicException('Pengembalian sparepart tidak boleh diubah.'));
        static::deleting(fn () => throw new LogicException('Pengembalian sparepart tidak boleh dihapus.'));
    }

    /** @return BelongsTo<User, $this> */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}
