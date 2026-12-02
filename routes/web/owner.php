<?php

use App\Modules\Reports\Controllers\OwnerController;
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
});
