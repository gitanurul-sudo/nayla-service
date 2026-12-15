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
 * Harga katalog global (CR-UJI-9): modal, harga toko (cabang yang jual sparepart lepas), harga
 * pasang normal + terendah. Diubah lewat PriceUpdate (tercatat siapa & kapan). Dinonaktifkan,
 * tidak dihapus (FR-ADM-INV-11).
 */
class SparePart extends Model
{
    protected $fillable = ['spare_part_category_id', 'name', 'variant', 'sku', 'min_stock', 'is_active'];

    /** Pemisah nama barang dan merek/kualitas pada nama lengkap (Slice 13A). */
    public const VARIANT_SEPARATOR = ' · ';

    /** Slice 12A: stok minimum awal 2 (form tambah sparepart langsung terisi 2). */
    protected $attributes = ['min_stock' => 2];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'is_active' => 'boolean',
            'min_stock' => 'integer',
            'price_list_doubles' => 'array',
            'cost_price' => 'integer',
            'shop_price' => 'integer',
            'install_price' => 'integer',
            'install_price_min' => 'integer',
            'prices_updated_at' => 'datetime',
        ];
    }

    /** @param Builder<self> $query */
    public function scopeActive(Builder $query): void
    {
        $query->where('is_active', true);
    }

    /**
     * Nama lengkap unik yang tampil di semua halaman: "LCD iPhone 11" + "GX Incell" →
     * "LCD iPhone 11 · GX Incell" (Slice 13A, keputusan 1a).
     */
    public static function composeName(string $baseName, ?string $variant): string
    {
        return $variant === null || $variant === '' ? $baseName : $baseName.self::VARIANT_SEPARATOR.$variant;
    }

    /** Kolom harga katalog (tidak mass-assignable; diubah lewat PriceUpdate). */
    public const PRICE_FIELDS = ['cost_price', 'shop_price', 'install_price', 'install_price_min'];

    public function hasPrices(): bool
    {
        return $this->install_price !== null || $this->cost_price !== null || $this->shop_price !== null;
    }

    /** Nama barang tanpa merek/kualitas (untuk form edit). */
    public function baseName(): string
    {
        $suffix = self::VARIANT_SEPARATOR.$this->variant;

        return $this->variant !== null && str_ends_with((string) $this->name, $suffix)
            ? mb_substr((string) $this->name, 0, mb_strlen((string) $this->name) - mb_strlen($suffix))
            : (string) $this->name;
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
