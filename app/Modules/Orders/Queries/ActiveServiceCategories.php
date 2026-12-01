<?php

namespace App\Modules\Orders\Queries;

use App\Modules\Orders\Models\ServiceCategory;
use Illuminate\Support\Facades\Cache;

/**
 * Daftar kategori layanan aktif untuk form (D6). Data GLOBAL → key cache global.
 * Cache berisi array biasa (bukan model) dan dihapus setiap kategori disimpan
 * (ServiceCategory::booted), jadi tidak pernah basi.
 */
final class ActiveServiceCategories
{
    public const CACHE_KEY = 'orders:service-categories:active';

    public const TTL_SECONDS = 3600;

    /**
     * @return list<array{id: int, name: string}>
     */
    public function all(): array
    {
        return Cache::remember(self::CACHE_KEY, self::TTL_SECONDS, fn () => ServiceCategory::query()
            ->active()
            ->orderBy('name')
            ->get(['id', 'name'])
            ->map(fn (ServiceCategory $category) => ['id' => (int) $category->id, 'name' => (string) $category->name])
            ->all());
    }

    public static function forget(): void
    {
        Cache::forget(self::CACHE_KEY);
    }
}
