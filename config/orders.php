<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Zona waktu periode nomor nota (G2)
    |--------------------------------------------------------------------------
    |
    | Periode YYMM pada nomor nota dihitung dengan zona ini. app.timezone
    | sengaja tetap UTC.
    |
    */

    'number_timezone' => 'Asia/Jakarta',

    /*
    |--------------------------------------------------------------------------
    | Kunci rahasia akses perangkat (TS-2-B)
    |--------------------------------------------------------------------------
    |
    | Kunci khusus PIN/password/pola, terpisah dari APP_KEY. Format
    | "base64:<32 byte>". Simpan di luar backup database. Kunci hilang =
    | nilai aktif tidak terbaca. Buat dengan: php artisan nayla:device-key
    |
    */

    'device_secret_key' => env('DEVICE_SECRET_KEY'),

];
