<?php

namespace App\Modules\Orders\Models;

use App\Modules\Users\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use LogicException;

/**
 * Serah terima perangkat ke pelanggan (FR-ADM-STS-12, FR-PUB-12; Slice 6). Satu per pesanan,
 * append-only. Dicatat lewat Payments (syarat lunas, 1a) — Orders hanya pemilik tabelnya.
 */
class DeviceHandover extends Model
{
    public const UPDATED_AT = null;

    public const DIAMBIL = 'diambil';

    public const DIKEMBALIKAN = 'dikembalikan';

    protected $fillable = ['order_id', 'kind', 'receiver_name', 'condition_note', 'handed_at', 'handed_by'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['handed_at' => 'datetime'];
    }

    protected static function booted(): void
    {
        static::updating(fn () => throw new LogicException('Serah terima tidak boleh diubah.'));
        static::deleting(fn () => throw new LogicException('Serah terima tidak boleh dihapus.'));
    }

    /** @return BelongsTo<User, $this> */
    public function handler(): BelongsTo
    {
        return $this->belongsTo(User::class, 'handed_by');
    }

    public function label(): string
    {
        return $this->kind === self::DIAMBIL ? 'Diambil pelanggan' : 'Dikembalikan tanpa perbaikan';
    }
}
