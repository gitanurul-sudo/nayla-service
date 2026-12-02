<?php

namespace App\Modules\Tracking\Models;

use App\Modules\Orders\Enums\ServiceStatus;
use App\Modules\Users\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use LogicException;

/**
 * Update yang dipublikasikan Admin untuk pelanggan (Slice 4; FR-PUB-08). Append-only.
 * Cabang ikut pesanan; ditulis lewat PublicationService dengan Order yang ter-scope cabang.
 */
class OrderPublication extends Model
{
    public const UPDATED_AT = null;

    public const NOTE_MAX = 500;

    protected $fillable = [];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['service_status' => ServiceStatus::class];
    }

    protected static function booted(): void
    {
        static::updating(fn () => throw new LogicException('Publikasi tidak boleh diubah.'));
        static::deleting(fn () => throw new LogicException('Publikasi tidak boleh dihapus.'));
    }

    /** @return BelongsTo<User, $this> */
    public function publisher(): BelongsTo
    {
        return $this->belongsTo(User::class, 'published_by');
    }
}
