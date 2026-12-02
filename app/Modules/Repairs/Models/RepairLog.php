<?php

namespace App\Modules\Repairs\Models;

use App\Modules\Users\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use LogicException;

/** Jejak perbaikan append-only (§16.6; OD-29). */
class RepairLog extends Model
{
    public const UPDATED_AT = null;

    public const SELESAI = 'selesai';

    public const DIKEMBALIKAN = 'dikembalikan';

    public const KERUSAKAN_TAMBAHAN = 'kerusakan_tambahan';

    public const SIAP_DIAMBIL = 'siap_diambil';

    public const NOTE_MAX = 1000;

    protected $fillable = ['order_id', 'type', 'note', 'created_by'];

    protected static function booted(): void
    {
        static::updating(fn () => throw new LogicException('Jejak perbaikan tidak boleh diubah.'));
        static::deleting(fn () => throw new LogicException('Jejak perbaikan tidak boleh dihapus.'));
    }

    /** @return BelongsTo<User, $this> */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function label(): string
    {
        return match ($this->type) {
            self::SELESAI => 'Perbaikan selesai (teknisi)',
            self::DIKEMBALIKAN => 'Dikembalikan ke teknisi',
            self::KERUSAKAN_TAMBAHAN => 'Laporan kerusakan tambahan',
            self::SIAP_DIAMBIL => 'Siap diambil',
            default => $this->type,
        };
    }
}
