<?php

namespace App\Modules\Inventory\Queries;

use App\Modules\Inventory\Models\DeviceModel;
use App\Modules\Inventory\Models\SparePartCategory;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;

/**
 * Pilihan dropdown kategori & model HP aktif (data GLOBAL, sama untuk semua cabang),
 * di-cache 1 hari dan dihapus pada event saved model (kunci tanpa branch_id
 * karena datanya bukan data cabang; ADR-001 §8).
 */
final class CatalogOptions
{
    public const TTL_SECONDS = 86400;

    /** @return Collection<int, SparePartCategory> */
    public function categories(): Collection
    {
        return Cache::remember(SparePartCategory::ACTIVE_CACHE_KEY, self::TTL_SECONDS, fn () => SparePartCategory::query()
            ->active()->orderBy('name')->get(['id', 'name']));
    }

    /** @return Collection<int, DeviceModel> */
    public function deviceModels(): Collection
    {
        return Cache::remember(DeviceModel::ACTIVE_CACHE_KEY, self::TTL_SECONDS, fn () => DeviceModel::query()
            ->active()->orderBy('brand')->orderBy('name')->get(['id', 'brand', 'name']));
    }
}
