<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    /**
     * Seed the application's database.
     *
     * Seeder sengaja TIDAK membuat akun staf. Akun default bawaan Laravel
     * (test@example.com / password) dihapus karena merupakan kredensial
     * yang diketahui publik (SRS §16.15).
     *
     * Akun Admin dan akun Teknisi dibuat dengan:
     *   php artisan nayla:staff-create
     */
    public function run(): void
    {
        //
    }
}
