<?php

namespace App\Modules\Reports;

use App\Modules\Customers\Contracts\CustomerInsights;
use App\Modules\Reports\Console\MarkUnclosedStoresCommand;
use App\Modules\Reports\Queries\CustomerInsightsQuery;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\Facades\View;
use Illuminate\Support\ServiceProvider;

/**
 * Service provider modul Reports (Slice 8). Reports hanya membaca data modul lain dan
 * menyediakan implementasi kontrak statistik untuk modul yang tidak boleh bergantung ke Orders.
 */
class ReportsServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->bind(CustomerInsights::class, CustomerInsightsQuery::class);
    }

    /** Slice 12C (5a): batas Tutup Toko harian, jam WIB. */
    public const MARK_UNCLOSED_AT = '23:00';

    public function boot(): void
    {
        if ($this->app->runningInConsole()) {
            $this->commands([MarkUnclosedStoresCommand::class]);
        }

        $this->callAfterResolving(Schedule::class, function (Schedule $schedule): void {
            $schedule->command(MarkUnclosedStoresCommand::class)
                ->dailyAt(self::MARK_UNCLOSED_AT)
                ->timezone((string) config('orders.number_timezone'))
                ->withoutOverlapping()
                ->onOneServer();
        });

        // Lonceng Owner: jumlah notifikasi belum dibaca (Slice 12C, 6a).
        View::composer('owner.layout', function ($view): void {
            $user = auth()->user();
            $view->with('unreadNotifications', $user !== null ? $user->unreadNotifications()->count() : 0);
        });
    }
}
