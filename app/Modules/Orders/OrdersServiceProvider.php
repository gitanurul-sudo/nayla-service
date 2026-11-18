<?php

namespace App\Modules\Orders;

use App\Modules\Orders\ViewComposers\CustomerLayoutNavigationComposer;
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
 *
 * Menyusul sesuai slice (belum ada di sini):
 * - Composer `customerDetailLinks` untuk riwayat servis (3.2.5).
 * - Gate::policy untuk OrderPolicy (3.2.6).
 * - Jadwal command; command terjadwal masih butuh persetujuan T4 (OPEN).
 */
class OrdersServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        //
    }

    public function boot(): void
    {
        View::composer(CustomerLayoutNavigationComposer::VIEW, CustomerLayoutNavigationComposer::class);
    }
}
