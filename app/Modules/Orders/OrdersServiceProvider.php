<?php

namespace App\Modules\Orders;

use App\Modules\Orders\Console\GenerateDeviceKeyCommand;
use App\Modules\Orders\Console\PruneOrphanPhotosCommand;
use App\Modules\Orders\Models\Order;
use App\Modules\Orders\Policies\OrderPolicy;
use App\Modules\Orders\Services\DeviceAccessVault;
use App\Modules\Orders\ViewComposers\CustomerDetailLinksComposer;
use App\Modules\Orders\ViewComposers\CustomerLayoutNavigationComposer;
use App\Modules\Orders\ViewComposers\TechnicianNavigationComposer;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\View;
use Illuminate\Support\ServiceProvider;

/**
 * Service provider modul Orders (T3 disetujui pemilik, didaftarkan di
 * bootstrap/providers.php pada Fase 3.2.2).
 *
 * Saat ini mendaftarkan:
 * - View Composer CustomerLayoutNavigationComposer untuk `admin.pelanggan.layout`,
 *   yang mengisi `$moduleNavLinks` (tautan Pesanan, Update Status, Kategori Layanan)
 *   sehingga view Customers tidak menyebut route Orders (AR-2).
 * - View Composer CustomerDetailLinksComposer untuk `admin.pelanggan.detail` (3.2.5).
 * - DeviceAccessVault dengan DEVICE_SECRET_KEY (TS-2-B, 3.2.3) dan command
 *   `nayla:device-key`.
 *
 * - Gate::policy OrderPolicy (3.2.6; akses Teknisi 3.2.7).
 * - View Composer TechnicianNavigationComposer untuk `teknisi.layout` (3.2.7).
 *
 * - Command `orders:prune-orphan-photos` + jadwal harian 03:00 WIB (T4 FINAL, 3.2.8).
 *   Jadwal hanya jalan bila server menjalankan `schedule:run` tiap menit (OD-27).
 */
class OrdersServiceProvider extends ServiceProvider
{
    /** Jam lokal (WIB) pembersihan foto yatim, di luar jam buka toko (T4). */
    public const PRUNE_PHOTOS_AT = '03:00';

    public function register(): void
    {
        $this->app->singleton(DeviceAccessVault::class, fn ($app) => new DeviceAccessVault(
            $app['config']->get('orders.device_secret_key'),
            $app['config']->get('app.key'),
        ));
    }

    public function boot(): void
    {
        Gate::policy(Order::class, OrderPolicy::class);

        View::composer(CustomerLayoutNavigationComposer::VIEW, CustomerLayoutNavigationComposer::class);
        View::composer(CustomerDetailLinksComposer::VIEW, CustomerDetailLinksComposer::class);
        View::composer(TechnicianNavigationComposer::VIEW, TechnicianNavigationComposer::class);

        if ($this->app->runningInConsole()) {
            $this->commands([GenerateDeviceKeyCommand::class, PruneOrphanPhotosCommand::class]);
        }

        $this->callAfterResolving(Schedule::class, function (Schedule $schedule): void {
            $schedule->command(PruneOrphanPhotosCommand::class)
                ->dailyAt(self::PRUNE_PHOTOS_AT)
                ->timezone(config('orders.number_timezone'))
                ->withoutOverlapping()
                ->onOneServer();
        });
    }
}
