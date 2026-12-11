<?php

/*
|--------------------------------------------------------------------------
| Backup (Slice 11B; keputusan 3a 4a; SRS §16.14, OD-27)
|--------------------------------------------------------------------------
| Backup = dump database (PHP, tanpa mysqldump) + file privat (disk local), dizip lalu dienkripsi
| dengan BACKUP_KEY (BUKAN APP_KEY). Kunci disimpan di luar server (password manager); tanpa kunci
| backup tidak bisa dibuka. Salinan ke luar server: disk 'offsite' (Cloudflare R2, OD-27).
*/

return [

    // base64 dari 32 byte acak; buat dengan: php artisan nayla:backup-key
    'key' => env('BACKUP_KEY'),

    'path' => env('BACKUP_PATH', storage_path('app/backups')),

    // Retensi SRS §16.14: 30 harian + 12 bulanan.
    'keep_daily' => 30,

    'keep_monthly' => 12,

    // Salinan luar server (OD-27). Kosong = mati (mis. di laptop dev). Isi 'offsite' di produksi.
    // Retensi 30 harian + 12 bulanan berlaku di luar server; di server cukup N backup terakhir
    // supaya disk hosting tidak penuh (tiap backup memuat semua foto).
    'offsite_disk' => env('BACKUP_OFFSITE_DISK'),

    'offsite_folder' => 'nayla-backups',

    'keep_local_with_offsite' => 3,

    // Jadwal harian (WIB). Butuh cron `schedule:run` di server (OD-27).
    'schedule_at' => '02:00',

];
