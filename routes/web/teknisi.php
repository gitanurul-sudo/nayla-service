<?php

use App\Modules\Diagnosis\Controllers\DiagnosisController;
use App\Modules\Diagnosis\Controllers\WorkHistoryController;
use App\Modules\Repairs\Controllers\TechnicianDashboardController;
use App\Modules\Repairs\Controllers\TechnicianQueueController;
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

    Route::get('/diagnosis', [DiagnosisController::class, 'index'])
        ->name('diagnosis');
});
