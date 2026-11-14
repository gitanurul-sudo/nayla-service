<?php

namespace App\Modules\Users\Console;

use App\Modules\Users\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;

/**
 * Mengganti password akun staf, misalnya rotasi password akun Teknisi
 * ketika ada teknisi yang berhenti. Session lama akun tersebut otomatis
 * berakhir karena route staf memakai middleware auth.session.
 */
class ResetStaffPasswordCommand extends Command
{
    protected $signature = 'nayla:staff-password {email : Email akun staf}';

    protected $description = 'Mengganti password akun staf (password diketik tersembunyi)';

    public function handle(): int
    {
        $user = User::where('email', Str::lower(trim((string) $this->argument('email'))))->first();

        if ($user === null) {
            $this->error('Akun tidak ditemukan.');

            return self::FAILURE;
        }

        $password = (string) $this->secret('Password baru (tidak ditampilkan)');
        $confirmation = (string) $this->secret('Ulangi password baru');

        $validator = Validator::make(
            ['password' => $password, 'password_confirmation' => $confirmation],
            ['password' => ['required', 'confirmed', StaffPassword::rule()]],
        );

        if ($validator->fails()) {
            foreach ($validator->errors()->all() as $message) {
                $this->error($message);
            }

            return self::FAILURE;
        }

        $user->forceFill(['password' => $password])->save();

        $this->info("Password akun {$user->email} diperbarui.");

        return self::SUCCESS;
    }
}
