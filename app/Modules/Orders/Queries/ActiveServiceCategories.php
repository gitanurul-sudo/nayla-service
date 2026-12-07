<?php

namespace App\Modules\Orders\Queries;

use App\Modules\Orders\Models\Order;
use App\Modules\Orders\Models\ServiceCategory;
use Illuminate\Support\Facades\Cache;

/**
 * Daftar kategori layanan untuk form dan filter (D6). Data GLOBAL → key cache global.
 * Cache berisi array biasa (bukan model) dan dihapus setiap kategori disimpan
 * (ServiceCategory::booted), jadi tidak pernah basi.
 */
final class ActiveServiceCategories
{
    public const CACHE_KEY = 'orders:service-categories:active';

    public const ALL_CACHE_KEY = 'orders:service-categories:all';

    public const TTL_SECONDS = 3600;

    /**
     * Kategori aktif (form pesanan baru).
     *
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

    /**
     * Semua kategori termasuk nonaktif (filter & rekap: pesanan lama tetap bisa dicari).
     *
     * @return list<array{id: int, name: string, is_active: bool}>
     */
    public function withInactive(): array
    {
        return Cache::remember(self::ALL_CACHE_KEY, self::TTL_SECONDS, fn () => ServiceCategory::query()
            ->orderByDesc('is_active')
            ->orderBy('name')
            ->get(['id', 'name', 'is_active'])
            ->map(fn (ServiceCategory $category) => [
                'id' => (int) $category->id,
                'name' => (string) $category->name,
                'is_active' => (bool) $category->is_active,
            ])
            ->all());
    }

    /**
     * Nilai filter ?kategori= yang sah: id kategori yang ada, "tanpa", atau null (semua).
     */
    public function parseFilter(mixed $value): int|string|null
    {
        $value = is_string($value) ? trim($value) : null;

        if ($value === Order::CATEGORY_NONE) {
            return Order::CATEGORY_NONE;
        }

        if ($value === null || ! ctype_digit($value)) {
            return null;
        }

        $id = (int) $value;

        return collect($this->withInactive())->contains('id', $id) ? $id : null;
    }

    public static function forget(): void
    {
        Cache::forget(self::CACHE_KEY);
        Cache::forget(self::ALL_CACHE_KEY);
    }
}
