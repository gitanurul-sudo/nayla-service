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
| Middleware auth + role teknisi ditambahkan pada Fase 1.2.
*/

Route::prefix('teknisi')->name('teknisi.')->group(function () {

    Route::get('/dashboard', [TechnicianDashboardController::class, 'index'])
        ->name('dashboard');

    Route::get('/antrean', [TechnicianQueueController::class, 'index'])
        ->name('antrean');

    Route::get('/riwayat', [WorkHistoryController::class, 'index'])
        ->name('riwayat');

    Route::get('/diagnosis', [DiagnosisController::class, 'index'])
        ->name('diagnosis');
});
