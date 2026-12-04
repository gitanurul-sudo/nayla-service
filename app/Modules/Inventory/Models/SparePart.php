<?php

namespace App\Modules\Inventory\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

/**
 * Katalog sparepart GLOBAL (OD-06): nama dipakai bersama 3 toko, stok per cabang.
 * Tanpa harga di Inventori Dasar. Dinonaktifkan, tidak dihapus (FR-ADM-INV-11).
 */
class SparePart extends Model
{
    protected $fillable = ['spare_part_category_id', 'name', 'sku', 'min_stock', 'is_active'];

    /** Slice 12A: stok minimum awal 2 (form tambah sparepart langsung terisi 2). */
    protected $attributes = ['min_stock' => 2];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['is_active' => 'boolean', 'min_stock' => 'integer'];
    }

    /** @param Builder<self> $query */
    public function scopeActive(Builder $query): void
    {
        $query->where('is_active', true);
    }

    /** @return BelongsTo<SparePartCategory, $this> */
    public function category(): BelongsTo
    {
        return $this->belongsTo(SparePartCategory::class, 'spare_part_category_id');
    }

    /** @return BelongsToMany<DeviceModel, $this> */
    public function deviceModels(): BelongsToMany
    {
        return $this->belongsToMany(DeviceModel::class, 'spare_part_device_model');
    }

    /**
     * Saldo cabang login (global scope StockBalance).
     *
     * @return HasOne<StockBalance, $this>
     */
    public function branchBalance(): HasOne
    {
        return $this->hasOne(StockBalance::class);
    }

    /** @return HasMany<StockMovement, $this> */
    public function movements(): HasMany
    {
        return $this->hasMany(StockMovement::class);
    }
}
