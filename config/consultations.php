<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Zona waktu kode & tampilan konsultasi
    |--------------------------------------------------------------------------
    |
    | Periode YYMM pada kode KS dan waktu tampil di Admin. app.timezone tetap UTC.
    |
    */

    'timezone' => 'Asia/Jakarta',

    /*
    |--------------------------------------------------------------------------
    | Batas kirim form publik (§9.3)
    |--------------------------------------------------------------------------
    |
    | Per alamat IP. IP hanya dipakai sebagai kunci rate limiter, tidak disimpan.
    |
    */

    'throttle' => [
        'max_attempts' => 5,
        'decay_minutes' => 10,
    ],

];
