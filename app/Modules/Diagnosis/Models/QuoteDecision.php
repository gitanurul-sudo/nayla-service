<?php

namespace App\Modules\Diagnosis\Models;

use App\Modules\Users\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use LogicException;

/** Keputusan pelanggan atas satu penawaran (§9.1). Append-only: tidak bisa diubah/dihapus. */
class QuoteDecision extends Model
{
    public const SETUJU = 'setuju';

    public const TOLAK = 'tolak';

    public const UPDATED_AT = null;

    protected $fillable = [];

    protected static function booted(): void
    {
        static::updating(fn () => throw new LogicException('Keputusan pelanggan tidak boleh diubah.'));
        static::deleting(fn () => throw new LogicException('Keputusan pelanggan tidak boleh dihapus.'));
    }

    /** @return BelongsTo<User, $this> */
    public function recorder(): BelongsTo
    {
        return $this->belongsTo(User::class, 'recorded_by');
    }
}
