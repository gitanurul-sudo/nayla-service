<?php

namespace App\Modules\Inventory;

use App\Modules\Inventory\Branches\BranchReadiness;
use App\Support\Branches\Contracts\BranchLifecycleCheck;
use Illuminate\Support\ServiceProvider;

/**
 * Service provider modul Inventory (Slice 9B): mendaftarkan syarat aktivasi / nonaktif cabang
 * (BranchReadiness) untuk `nayla:branch-activate`.
 */
class InventoryServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->tag([BranchReadiness::class], BranchLifecycleCheck::TAG);
    }
}
