<?php

/*
|--------------------------------------------------------------------------
| Web Routes — Loader
|--------------------------------------------------------------------------
| Route dipisah per area. Urutan pemuatan dipertahankan sama dengan
| urutan route lama agar perilaku pencocokan route tidak berubah.
|
| - public.php  : halaman pelanggan (tanpa login)
| - auth.php    : portal login staff (satu pintu untuk Admin dan Teknisi)
| - admin.php   : halaman Admin
| - teknisi.php : halaman Teknisi
| - owner.php   : halaman Owner (Slice 10; baca semua cabang)
*/

require __DIR__.'/web/public.php';
require __DIR__.'/web/auth.php';
require __DIR__.'/web/admin.php';
require __DIR__.'/web/teknisi.php';
require __DIR__.'/web/owner.php';
