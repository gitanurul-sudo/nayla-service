<?php

namespace App\Modules\Orders;

use App\Modules\Orders\Console\GenerateDeviceKeyCommand;
use App\Modules\Orders\Models\Order;
use App\Modules\Orders\Policies\OrderPolicy;
use App\Modules\Orders\Services\DeviceAccessVault;
use App\Modules\Orders\ViewComposers\CustomerDetailLinksComposer;
use App\Modules\Orders\ViewComposers\CustomerLayoutNavigationComposer;
use App\Modules\Orders\ViewComposers\TechnicianNavigationComposer;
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
 * Menyusul sesuai slice (belum ada di sini):
 * - Jadwal command; command terjadwal masih butuh persetujuan T4 (OPEN).
 */
class OrdersServiceProvider extends ServiceProvider
{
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
            $this->commands([GenerateDeviceKeyCommand::class]);
        }
    }
}
