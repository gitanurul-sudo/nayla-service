<?php

namespace App\Modules\Tracking;

use App\Modules\Tracking\Models\OrderPublication;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\View;
use Illuminate\Support\ServiceProvider;
use Illuminate\View\View as ViewInstance;

/**
 * Service provider modul Tracking (Slice 4).
 *
 * - Rate limiter `tracking`: 10 percobaan cek status per menit per IP (§9.3, OD-32). IP hanya
 *   kunci limiter, tidak disimpan.
 * - Composer untuk panel "Update untuk Pelanggan" di detail pesanan Admin: Orders tidak boleh
 *   bergantung pada Tracking, jadi datanya disuntikkan dari sini.
 */
class TrackingServiceProvider extends ServiceProvider
{
    public const RATE_LIMITER = 'tracking';

    public const ATTEMPTS_PER_MINUTE = 10;

    public const ADMIN_PANEL_VIEW = 'tracking.admin-publications';

    public function boot(): void
    {
        RateLimiter::for(self::RATE_LIMITER, fn (Request $request) => Limit::perMinute(self::ATTEMPTS_PER_MINUTE)
            ->by('tracking|'.$request->ip()));

        View::composer(self::ADMIN_PANEL_VIEW, function (ViewInstance $view): void {
            $order = $view->getData()['order'] ?? null;

            $view->with('publications', $order === null ? collect() : OrderPublication::query()
                ->where('order_id', $order->getKey())
                ->with('publisher:id,name')
                ->orderByDesc('id')
                ->get());
        });
    }
}
