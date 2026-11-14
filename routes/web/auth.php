<?php

use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| PORTAL LOGIN STAFF
|--------------------------------------------------------------------------
| Masih tampilan frontend saja. Login sungguhan, redirect berdasarkan role,
| dan penutupan registrasi publik dikerjakan pada Fase 1.2 (Authentication).
*/

Route::view('/login', 'auth.login')->name('login');

Route::view('/register', 'auth.register')->name('register');
