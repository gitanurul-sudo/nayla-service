<?php

use App\Modules\Authentication\Controllers\TwoFactorSettingsController;
use App\Modules\Purchases\Controllers\OwnerStockInController;
use App\Modules\Reports\Controllers\OwnerController;
use App\Modules\Reports\Controllers\OwnerDailyReportController;
use App\Modules\Reports\Controllers\OwnerNotificationController;
use App\Modules\Reports\Controllers\OwnerServiceController;
use App\Modules\Reports\Controllers\OwnerStockController;
use App\Modules\Users\Controllers\Owner\StoreAccountController;
use App\Modules\Users\Controllers\Owner\StoreBranchController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| OWNER (Slice 10)
|--------------------------------------------------------------------------
| Hanya akun role owner. Owner tidak terikat cabang, jadi TIDAK memakai staff.branch; data
| ber-cabang dibaca per cabang lewat OwnerBranchContext (tulis data ber-cabang ditolak).
*/

Route::prefix('owner')->name('owner.')->middleware(['auth', 'auth.session', 'role:owner'])->group(function () {
    Route::get('/dashboard', [OwnerController::class, 'dashboard'])->name('dashboard');
    Route::get('/dashboard/ekspor', [OwnerController::class, 'export'])->name('ekspor');
    Route::get('/audit-log', [OwnerController::class, 'audit'])->name('audit');

    // Slice 10B: akun toko & toko.
    Route::get('/akun', [StoreAccountController::class, 'index'])->name('akun');
    Route::post('/akun', [StoreAccountController::class, 'store'])->name('akun.store');
    Route::post('/akun/{account}/reset-password', [StoreAccountController::class, 'resetPassword'])
        ->whereNumber('account')->name('akun.reset');
    Route::post('/akun/{account}/keluarkan-perangkat', [StoreAccountController::class, 'endSession'])
        ->whereNumber('account')->middleware('throttle:20,1')->name('akun.perangkat');
    Route::patch('/akun/{account}/status', [StoreAccountController::class, 'status'])
        ->whereNumber('account')->name('akun.status');
    Route::get('/cabang', [StoreBranchController::class, 'index'])->name('cabang');
    Route::patch('/cabang/{branch}/alamat', [StoreBranchController::class, 'address'])->whereNumber('branch')->name('cabang.alamat');
    Route::patch('/cabang/{branch}/status', [StoreBranchController::class, 'status'])->whereNumber('branch')->name('cabang.status');

    // Slice 12B: laporan service per cabang + pesanan macet (baca saja).
    Route::get('/layanan', [OwnerServiceController::class, 'index'])->name('layanan');
    // Slice 12C: laporan harian semua toko + lonceng notifikasi.
    Route::get('/laporan-harian', [OwnerDailyReportController::class, 'index'])->name('laporan-harian');
    Route::get('/notifikasi', [OwnerNotificationController::class, 'index'])->name('notifikasi');
    Route::post('/notifikasi/baca-semua', [OwnerNotificationController::class, 'readAll'])->name('notifikasi.baca');
    Route::get('/layanan/{branch:code}/{order}', [OwnerServiceController::class, 'show'])->whereNumber('order')->name('layanan.nota');

    // Slice 12A: stok sparepart semua cabang (baca saja).
    Route::get('/stok', [OwnerStockController::class, 'index'])->name('stok');
    Route::get('/stok/daftar-belanja', [OwnerStockController::class, 'export'])->name('stok.ekspor');
    Route::get('/stok/{part}', [OwnerStockController::class, 'show'])->whereNumber('part')->name('stok.part');
    // CR-UJI-32: barang datang dicatat sekali lalu dibagi ke toko dengan + / −.
    Route::get('/bagi-stok', [OwnerStockInController::class, 'create'])->name('bagi-stok');
    Route::post('/bagi-stok', [OwnerStockInController::class, 'store'])->name('bagi-stok.store');
    // Slice 13A: masuk ke kelola stok toko aktif pertama (pilih toko lain di sidebar).
    Route::get('/kelola-stok', [OwnerStockController::class, 'manage'])->name('kelola-stok');

    // Slice 11A: keamanan akun Owner (2FA, kode cadangan).
    Route::get('/keamanan', [TwoFactorSettingsController::class, 'show'])->name('keamanan');
    Route::post('/keamanan/atur-ulang-2fa', [TwoFactorSettingsController::class, 'reset'])
        ->middleware('throttle:5,1')->name('keamanan.reset');
    Route::post('/keamanan/keluarkan-perangkat-lain', [TwoFactorSettingsController::class, 'endOtherSessions'])
        ->middleware('throttle:5,1')->name('keamanan.sesi');
    Route::post('/keamanan/kode-cadangan', [TwoFactorSettingsController::class, 'regenerate'])
        ->middleware('throttle:5,1')->name('keamanan.kode');
});

// Slice 13A (keputusan 3a): Owner mengelola sparepart & stok toko mana pun. Halaman/controller sama
// dengan Admin (routes/web/partials/inventory.php); cabang = {branch} lewat OwnerActsForBranch.
Route::prefix('owner/toko/{branch}')->name('owner.toko.')
    ->middleware(['auth', 'auth.session', 'role:owner', 'owner.branch'])
    ->where(['branch' => 'NS[0-9]{2}'])
    ->group(function () {
        require __DIR__.'/partials/inventory.php';
    });
