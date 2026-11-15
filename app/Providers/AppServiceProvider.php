<?php

namespace App\Providers;

use App\Support\Branches\SystemBranchContext;
use Illuminate\Support\Facades\Vite;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        // Konteks cabang sistem menyimpan status selama run(); scoped agar
        // tidak bocor antar request/job (ADR-001 §7.3 C, §7.4).
        $this->app->scoped(SystemBranchContext::class);
    }

    public function boot(): void
    {
        Vite::createAssetPathsUsing(function ($path, $secure) {
            return '/'.ltrim($path, '/');
        });
    }
}
