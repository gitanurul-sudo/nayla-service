<?php

namespace App\Modules\Inventory\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Cache;

/** Model HP global (OD-07; FR-ADM-INV-07). Dinonaktifkan, tidak dihapus. */
class DeviceModel extends Model
{
    public const ACTIVE_CACHE_KEY = 'inventory:device-models:active';

    protected $fillable = ['brand', 'name'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['is_active' => 'boolean'];
    }

    protected static function booted(): void
    {
        static::saved(fn () => Cache::forget(self::ACTIVE_CACHE_KEY));
    }

    /** @param Builder<self> $query */
    public function scopeActive(Builder $query): void
    {
        $query->where('is_active', true);
    }

    public function label(): string
    {
        return "{$this->brand} {$this->name}";
    }
}
