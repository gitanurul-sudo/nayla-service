<?php

namespace App\Modules\Consultations\Models;

use App\Modules\Users\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use LogicException;

/** Riwayat upaya kontak (OD-19). Append-only: tanpa update/delete. */
class ConsultationContactAttempt extends Model
{
    public const UPDATED_AT = null;

    protected $fillable = ['contacted_by'];

    public static function booted(): void
    {
        static::updating(fn () => throw new LogicException('Riwayat kontak tidak boleh diubah.'));
        static::deleting(fn () => throw new LogicException('Riwayat kontak tidak boleh dihapus.'));
    }

    /** @return BelongsTo<User, $this> */
    public function contactor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'contacted_by');
    }
}
