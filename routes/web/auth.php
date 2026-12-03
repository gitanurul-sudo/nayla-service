<?php

use App\Modules\Authentication\Controllers\LoginController;
use App\Modules\Authentication\Controllers\PasswordChangeController;
use App\Modules\Authentication\Controllers\TwoFactorChallengeController;
use App\Modules\Authentication\Controllers\TwoFactorSetupController;
use Illuminate\Routing\RedirectController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| PORTAL LOGIN STAFF
|--------------------------------------------------------------------------
| Satu pintu masuk untuk Admin dan Teknisi; tujuan setelah login
| ditentukan dari role akun (SRS §9.3, §16.3).
*/

Route::middleware('guest')->group(function () {

    Route::get('/login', [LoginController::class, 'create'])
        ->name('login');

    // Throttle per IP sebagai lapisan kedua; batas per email+IP ada di LoginRequest.
    Route::post('/login', [LoginController::class, 'store'])
        ->middleware('throttle:20,1')
        ->name('login.attempt');

    // Slice 11A: langkah kedua login untuk akun dengan 2FA aktif (Owner).
    Route::get('/login/verifikasi', [TwoFactorChallengeController::class, 'create'])
        ->name('two-factor.challenge');
    Route::post('/login/verifikasi', [TwoFactorChallengeController::class, 'store'])
        ->middleware('throttle:10,1')
        ->name('two-factor.verify');

    // Registrasi staf publik ditutup (SRS §1.2, §9.3, §14.2.2).
    // URL dan nama route dipertahankan agar tautan lama tidak rusak,
    // tetapi diarahkan ke portal login. Tidak ada route POST /register.
    Route::get('/register', '\\'.RedirectController::class)
        ->defaults('destination', '/login')
        ->defaults('status', 302)
        ->name('register');
});

// Slice 10B: ganti password sendiri (wajib setelah dibuat / di-reset Owner).
Route::middleware(['auth', 'auth.session'])->group(function () {
    Route::get('/akun/ganti-password', [PasswordChangeController::class, 'edit'])->name('password.change');
    Route::put('/akun/ganti-password', [PasswordChangeController::class, 'update'])
        ->middleware('throttle:10,1')->name('password.change.update');

    // Slice 11A: pasang 2FA (wajib untuk Owner).
    Route::get('/akun/2fa', [TwoFactorSetupController::class, 'show'])->name('two-factor.setup');
    Route::post('/akun/2fa', [TwoFactorSetupController::class, 'confirm'])
        ->middleware('throttle:10,1')->name('two-factor.confirm');
});

Route::post('/logout', [LoginController::class, 'destroy'])
    ->middleware('auth')
    ->name('logout');
