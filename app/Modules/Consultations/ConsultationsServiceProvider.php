<?php

namespace App\Modules\Consultations;

use App\Modules\Consultations\Console\PruneOrphanConsultationPhotosCommand;
use App\Support\Branches\PublicBranchContext;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\View;
use Illuminate\Support\ServiceProvider;

/**
 * Service provider modul Consultations (Slice 2).
 *
 * - Rate limiter `consultations` untuk POST form publik (§9.3): default 5 per
 *   10 menit per IP. IP hanya kunci limiter, tidak disimpan di database.
 * - Pembersihan foto konsultasi yatim harian 03:30 WIB (setelah foto pesanan 03:00;
 *   menit kelipatan 6 karena cron hosting tiap 6 menit).
 */
class ConsultationsServiceProvider extends ServiceProvider
{
    public const RATE_LIMITER = 'consultations';

    public const PRUNE_PHOTOS_AT = '03:30';

    public function boot(): void
    {
        RateLimiter::for(self::RATE_LIMITER, function (Request $request) {
            return Limit::perMinutes(
                (int) config('consultations.throttle.decay_minutes'),
                (int) config('consultations.throttle.max_attempts'),
            )->by('consultation|'.$request->ip());
        });

        // OD-04: daftar toko aktif untuk pilihan di form konsultasi publik.
        View::composer('customer.sections.konsultasi', function ($view): void {
            $view->with('consultationBranches', app(PublicBranchContext::class)->activeBranches());
        });

        if ($this->app->runningInConsole()) {
            $this->commands([PruneOrphanConsultationPhotosCommand::class]);
        }

        $this->callAfterResolving(Schedule::class, function (Schedule $schedule): void {
            $schedule->command(PruneOrphanConsultationPhotosCommand::class)
                ->dailyAt(self::PRUNE_PHOTOS_AT)
                ->timezone(config('consultations.timezone'))
                ->withoutOverlapping()
                ->onOneServer();
        });
    }
}
