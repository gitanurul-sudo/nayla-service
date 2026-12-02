<?php

use App\Http\Controllers\customer\homeController;
use App\Modules\Consultations\ConsultationsServiceProvider;
use App\Modules\Consultations\Controllers\PublicConsultationController;
use App\Modules\Tracking\Controllers\PublicTrackingController;
use App\Modules\Tracking\TrackingServiceProvider;
use Illuminate\Routing\RedirectController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| PUBLIC / CUSTOMER
|--------------------------------------------------------------------------
| Konsep One Page Website: semua section ditampilkan melalui customer.home.
*/

// Halaman utama Customer
Route::get('/beranda', [homeController::class, 'index'])
    ->name('customer.home');

// Homepage publik default: halaman Customer yang sama dengan /beranda.
// View pilih-akses tetap disimpan (belum dihapus) tetapi tidak lagi dipakai route.
Route::get('/', [homeController::class, 'index']);

// Dashboard Customer
Route::get('/customer/dashboard', [homeController::class, 'index'])
    ->name('customer.dashboard');

// Navigasi menuju section di halaman utama.
Route::redirect('/customer/layanan', '/#layanan')
    ->name('customer.layanan');

Route::redirect('/customer/lokasi', '/#lokasi')
    ->name('customer.lokasi');

// Khusus konsultasi: GET/HEAD saja (bukan ANY seperti Route::redirect),
// agar tidak bertumpuk dengan POST /customer/konsultasi (submit formulir).
// Tetap redirect 302 ke /#konsultasi melalui RedirectController bawaan Laravel.
// Action ditulis sama persis dengan yang dipakai Route::redirect di Laravel.
Route::get('/customer/konsultasi', '\\'.RedirectController::class)
    ->defaults('destination', '/#konsultasi')
    ->defaults('status', 302)
    ->name('customer.konsultasi');

Route::redirect('/customer/status', '/#cek-status')
    ->name('customer.status');

// Cek status pesanan (Slice 4): nomor nota + 4 digit WA, throttle 10/menit/IP (IP tidak disimpan).
Route::post('/customer/status/cek', [PublicTrackingController::class, 'lookup'])
    ->middleware('throttle:'.TrackingServiceProvider::RATE_LIMITER)
    ->name('customer.status.cek');
Route::get('/customer/status/hasil', [PublicTrackingController::class, 'show'])
    ->name('customer.status.hasil');
Route::post('/customer/status/keluar', [PublicTrackingController::class, 'forget'])
    ->name('customer.status.keluar');

// Memproses formulir konsultasi
// Throttle 5 kiriman / 10 menit / IP + honeypot di request (§9.3, Slice 2).
Route::post('/customer/konsultasi', [PublicConsultationController::class, 'store'])
    ->middleware('throttle:'.ConsultationsServiceProvider::RATE_LIMITER)
    ->name('customer.konsultasi.submit');

// Halaman konfirmasi konsultasi
Route::get('/customer/konsultasi/sukses', [PublicConsultationController::class, 'success'])
    ->name('customer.konsultasi.sukses');
