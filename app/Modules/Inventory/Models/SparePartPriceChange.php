<?php

namespace App\Modules\Inventory\Models;

use App\Modules\Users\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Riwayat harga katalog (CR-UJI-9), append-only: menyimpan harga SETELAH perubahan, sumber
 * (manual / import) dan siapa. Ditulis hanya oleh PriceUpdate.
 */
class SparePartPriceChange extends Model
{
    public const UPDATED_AT = null;

    protected $fillable = [];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'cost_price' => 'integer',
            'shop_price' => 'integer',
            'install_price' => 'integer',
            'install_price_min' => 'integer',
            'created_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<User, $this> */
    public function changer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'changed_by');
    }
}
