<?php

namespace App\Modules\Warranties\Models;

use App\Modules\Warranties\Enums\WarrantyKind;
use App\Support\Branches\BelongsToBranch;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use LogicException;

/**
 * Garansi tersimpan per item saat serah terima (§14.3.1–§14.3.4; OD-18). Append-only: masa garansi
 * tidak berubah walau default kategori berubah; klaim tidak memperpanjang masa garansi.
 */
class WarrantyItem extends Model
{
    use BelongsToBranch;

    public const UPDATED_AT = null;

    protected $fillable = ['order_id', 'kind', 'spare_part_id', 'label', 'quantity', 'days', 'starts_on', 'ends_on'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'kind' => WarrantyKind::class,
            'quantity' => 'integer',
            'days' => 'integer',
            'starts_on' => 'immutable_date',
            'ends_on' => 'immutable_date',
        ];
    }

    protected static function booted(): void
    {
        static::updating(fn () => throw new LogicException('Garansi tidak boleh diubah.'));
        static::deleting(fn () => throw new LogicException('Garansi tidak boleh dihapus.'));
    }

    /** @return HasMany<WarrantyClaim, $this> */
    public function claims(): HasMany
    {
        return $this->hasMany(WarrantyClaim::class);
    }

    public function isActive(?CarbonImmutable $today = null): bool
    {
        $today ??= CarbonImmutable::now(config('orders.number_timezone'))->startOfDay();

        return $this->ends_on->greaterThanOrEqualTo($today->startOfDay());
    }
}
