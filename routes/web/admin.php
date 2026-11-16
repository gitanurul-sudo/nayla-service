<?php

use App\Modules\Consultations\Controllers\AdminConsultationController;
use App\Modules\Customers\Controllers\CustomerController;
use App\Modules\Orders\Controllers\OrderController;
use App\Modules\Orders\Controllers\OrderStatusController;
use App\Modules\Reports\Controllers\AdminDashboardController;
use App\Modules\Reports\Controllers\ReportController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| ADMIN
|--------------------------------------------------------------------------
| Hanya akun role admin. auth.session mengakhiri session lama
| jika password akun diganti. staff.branch menolak akun tanpa cabang
| valid dan aktif (ADR-001 §7.3 A).
*/

Route::prefix('admin')->name('admin.')->middleware(['auth', 'auth.session', 'role:admin', 'staff.branch'])->group(function () {

    Route::get('/dashboard', [AdminDashboardController::class, 'index'])
        ->name('dashboard');

    Route::get('/pesanan', [OrderController::class, 'index'])
        ->name('pesanan');

    // Manajemen Pelanggan — data global lintas cabang, khusus Admin.
    // Sengaja tanpa route hapus: riwayat servis harus tetap terjaga.
    Route::get('/pelanggan', [CustomerController::class, 'index'])
        ->name('pelanggan');
    Route::get('/pelanggan/tambah', [CustomerController::class, 'create'])
        ->name('pelanggan.create');
    Route::post('/pelanggan', [CustomerController::class, 'store'])
        ->name('pelanggan.store');
    Route::get('/pelanggan/{customer}', [CustomerController::class, 'show'])
        ->whereNumber('customer')->name('pelanggan.show');
    Route::get('/pelanggan/{customer}/edit', [CustomerController::class, 'edit'])
        ->whereNumber('customer')->name('pelanggan.edit');
    Route::put('/pelanggan/{customer}', [CustomerController::class, 'update'])
        ->whereNumber('customer')->name('pelanggan.update');

    Route::get('/laporan', [ReportController::class, 'index'])
        ->name('laporan');

    // Halaman Update Status Admin
    Route::get('/update-status', [OrderStatusController::class, 'index'])
        ->name('update-status');

    // Sebelumnya tanpa nama; nama ditambahkan, URL tetap sama.
    Route::get('/konsultasi', [AdminConsultationController::class, 'index'])
        ->name('konsultasi');
});
