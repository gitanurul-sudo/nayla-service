<?php

use App\Modules\Authentication\Controllers\LoginController;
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

    // Registrasi staf publik ditutup (SRS §1.2, §9.3, §14.2.2).
    // URL dan nama route dipertahankan agar tautan lama tidak rusak,
    // tetapi diarahkan ke portal login. Tidak ada route POST /register.
    Route::get('/register', '\\'.RedirectController::class)
        ->defaults('destination', '/login')
        ->defaults('status', 302)
        ->name('register');
});

Route::post('/logout', [LoginController::class, 'destroy'])
    ->middleware('auth')
    ->name('logout');
