<?php

namespace App\Modules\Inventory;

use App\Modules\Inventory\Branches\BranchReadiness;
use App\Modules\Inventory\Models\DeviceModel;
use App\Modules\Inventory\Queries\CatalogOptions;
use App\Support\Branches\Contracts\BranchLifecycleCheck;
use Illuminate\Support\Facades\View;
use Illuminate\Support\ServiceProvider;

/**
 * Service provider modul Inventory (Slice 9B): mendaftarkan syarat aktivasi / nonaktif cabang
 * (BranchReadiness) untuk `nayla:branch-activate`, dan daftar model HP untuk pilihan perangkat
 * di form pesanan (view `inventory.device-model-options`, tanpa modul Orders bergantung ke Inventory).
 */
class InventoryServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->tag([BranchReadiness::class], BranchLifecycleCheck::TAG);
    }

    public function boot(): void
    {
        View::composer('inventory.device-model-options', function ($view): void {
            $view->with('deviceModelOptions', app(CatalogOptions::class)->deviceModels()
                ->map(fn (DeviceModel $model) => [$model->brand, $model->name])->values()->all());
        });
    }
}
