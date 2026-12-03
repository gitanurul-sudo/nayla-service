<?php

/*
|--------------------------------------------------------------------------
| Backup (Slice 11B; keputusan 3a 4a; SRS §16.14, OD-27)
|--------------------------------------------------------------------------
| Backup = dump database (PHP, tanpa mysqldump) + file privat (disk local), dizip lalu dienkripsi
| dengan BACKUP_KEY (BUKAN APP_KEY). Kunci disimpan di luar server (password manager); tanpa kunci
| backup tidak bisa dibuka. Salinan ke luar server menyusul setelah hosting dipilih (OD-27).
*/

return [

    // base64 dari 32 byte acak; buat dengan: php artisan nayla:backup-key
    'key' => env('BACKUP_KEY'),

    'path' => env('BACKUP_PATH', storage_path('app/backups')),

    // Retensi SRS §16.14: 30 harian + 12 bulanan.
    'keep_daily' => 30,

    'keep_monthly' => 12,

    // Jadwal harian (WIB). Butuh cron `schedule:run` di server (OD-27).
    'schedule_at' => '02:00',

];
