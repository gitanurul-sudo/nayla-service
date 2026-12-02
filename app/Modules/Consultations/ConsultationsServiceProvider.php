<?php

namespace App\Modules\Consultations;

use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;

/**
 * Service provider modul Consultations (Slice 2).
 *
 * - Rate limiter `consultations` untuk POST form publik (§9.3): default 5 per
 *   10 menit per IP. IP hanya kunci limiter, tidak disimpan di database.
 */
class ConsultationsServiceProvider extends ServiceProvider
{
    public const RATE_LIMITER = 'consultations';

    public function boot(): void
    {
        RateLimiter::for(self::RATE_LIMITER, function (Request $request) {
            return Limit::perMinutes(
                (int) config('consultations.throttle.decay_minutes'),
                (int) config('consultations.throttle.max_attempts'),
            )->by('consultation|'.$request->ip());
        });
    }
}
