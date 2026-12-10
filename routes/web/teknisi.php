<?php

use App\Modules\Diagnosis\Controllers\DiagnosisController;
use App\Modules\Diagnosis\Controllers\WorkHistoryController;
use App\Modules\Orders\Controllers\DeviceAccessController;
use App\Modules\Orders\Controllers\OrderPhotoController;
use App\Modules\Orders\Controllers\TechnicianOrderController;
use App\Modules\Repairs\Controllers\TechnicianDashboardController;
use App\Modules\Repairs\Controllers\TechnicianQueueController;
use App\Modules\Repairs\Controllers\TechnicianRepairController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| TEKNISI
|--------------------------------------------------------------------------
| Hanya akun role teknisi. auth.session mengakhiri session lama
| jika password akun diganti (misalnya rotasi password akun Teknisi).
| staff.branch menolak akun tanpa cabang valid dan aktif (ADR-001 §7.3 A).
*/

Route::prefix('teknisi')->name('teknisi.')->middleware(['auth', 'auth.session', 'role:teknisi', 'staff.branch'])->group(function () {

    Route::get('/dashboard', [TechnicianDashboardController::class, 'index'])
        ->name('dashboard');

    Route::get('/antrean', [TechnicianQueueController::class, 'index'])
        ->name('antrean');

    Route::get('/riwayat', [WorkHistoryController::class, 'index'])
        ->name('riwayat');

    // Fase 3.2.7 — detail baca-saja (D5, G1b), foto & nilai akses hanya saat penugasan aktif (G1, AR-4).
    // Sengaja tanpa route ubah: Teknisi tidak mengubah status/penugasan/prioritas di 3.2.
    Route::get('/pesanan/{order}', [TechnicianOrderController::class, 'show'])
        ->whereNumber('order')->name('pesanan.show');
    Route::get('/pesanan/{order}/foto/{photo}', [OrderPhotoController::class, 'showForTechnician'])
        ->whereNumber(['order', 'photo'])->name('pesanan.foto');
    Route::post('/pesanan/{order}/akses', [DeviceAccessController::class, 'revealForTechnician'])
        ->whereNumber('order')->middleware('throttle:device-access')->name('pesanan.akses');

    Route::get('/diagnosis', [DiagnosisController::class, 'index'])
        ->name('diagnosis');

    // Slice 3A — diagnosis bersama (G11b). Hanya penugasan aktif (404 selain itu); tanpa setujui.
    Route::get('/pesanan/{order}/diagnosis', [DiagnosisController::class, 'show'])
        ->whereNumber('order')->name('diagnosis.show');
    Route::post('/pesanan/{order}/diagnosis/mulai', [DiagnosisController::class, 'start'])
        ->whereNumber('order')->name('diagnosis.mulai');
    Route::post('/pesanan/{order}/diagnosis/draft', [DiagnosisController::class, 'draft'])
        ->whereNumber('order')->name('diagnosis.draft');
    Route::post('/pesanan/{order}/diagnosis/kirim', [DiagnosisController::class, 'submit'])
        ->whereNumber('order')->name('diagnosis.kirim');
    Route::post('/pesanan/{order}/diagnosis/langsung', [DiagnosisController::class, 'walkIn'])
        ->whereNumber('order')->name('diagnosis.langsung');
    Route::post('/pesanan/{order}/diagnosis/foto', [DiagnosisController::class, 'photos'])
        ->whereNumber('order')->name('diagnosis.foto');

    // Slice 5B — perbaikan (OD-29, §14.4.4, §16.6). Hanya penugasan aktif (404 selain itu).
    // Sengaja tanpa Siap Diambil / pengembalian sparepart: itu aksi Admin (keputusan 4a/5a).
    Route::post('/pesanan/{order}/pemakaian', [TechnicianRepairController::class, 'usage'])
        ->whereNumber('order')->name('pesanan.pemakaian');
    Route::post('/pesanan/{order}/perbaikan-selesai', [TechnicianRepairController::class, 'complete'])
        ->whereNumber('order')->name('pesanan.selesai');
    Route::post('/pesanan/{order}/kerusakan-tambahan', [TechnicianRepairController::class, 'extraDamage'])
        ->whereNumber('order')->name('pesanan.kerusakan');
});
