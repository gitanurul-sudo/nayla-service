<?php

namespace App\Modules\Orders\Models;

use App\Modules\Orders\Enums\DeviceAccessMethod;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Akses perangkat per pesanan (G1, TS-2-B). Kolom secret = ciphertext.
 * Ditulis/dibaca HANYA lewat DeviceAccessVault; tidak ada isian massal.
 * secret disembunyikan dari serialisasi (toArray/JSON/queue).
 *
 * @property DeviceAccessMethod $method
 * @property string|null $secret
 */
class OrderDeviceAccess extends Model
{
    protected $fillable = [];

    protected $hidden = ['secret'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'method' => DeviceAccessMethod::class,
            'cleared_at' => 'datetime',
        ];
    }

    public function hasSecret(): bool
    {
        return $this->secret !== null;
    }

    /** @return BelongsTo<Order, $this> */
    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }
}
