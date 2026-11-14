<?php

namespace App\Modules\Users\Console;

use App\Modules\Users\Enums\Role;
use App\Modules\Users\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

/**
 * Provisioning akun staf tanpa password hardcoded (SRS §16.3, §16.15).
 *
 * Password diketik secara tersembunyi dua kali, langsung di-hash oleh model,
 * dan tidak pernah dicetak atau dicatat ke log.
 */
class CreateStaffUserCommand extends Command
{
    protected $signature = 'nayla:staff-create
        {--role= : admin atau teknisi}
        {--name= : Nama yang ditampilkan}
        {--email= : Email untuk login}';

    protected $description = 'Membuat akun staf (Admin atau Teknisi)';

    public function handle(): int
    {
        $roles = array_map(fn (Role $role) => $role->value, Role::cases());
        $role = Role::tryFrom((string) ($this->option('role') ?: $this->choice('Role akun', $roles)));

        if ($role === null) {
            $this->error('Role harus salah satu dari: '.implode(', ', $roles).'.');

            return self::FAILURE;
        }

        // V1 direncanakan memakai satu Admin dan satu Teknisi, tetapi jumlah akun
        // sengaja TIDAK dibatasi sistem (persiapan multi-cabang, lihat
        // docs/architecture/ADR-001-multi-cabang.md). Hanya pemberitahuan.
        $existing = User::where('role', $role->value)->count();

        if ($existing > 0) {
            $this->warn("Catatan: sudah ada {$existing} akun {$role->label()}. Akun baru tetap dibuat.");
        }

        $name = (string) ($this->option('name') ?: $this->ask('Nama'));
        $email = Str::lower(trim((string) ($this->option('email') ?: $this->ask('Email'))));
        $password = (string) $this->secret('Password (tidak ditampilkan)');
        $confirmation = (string) $this->secret('Ulangi password');

        $validator = Validator::make(
            compact('name', 'email', 'password') + ['password_confirmation' => $confirmation],
            [
                'name' => ['required', 'string', 'max:255'],
                'email' => ['required', 'email', 'max:255', Rule::unique('users', 'email')],
                'password' => ['required', 'confirmed', StaffPassword::rule()],
            ],
        );

        if ($validator->fails()) {
            foreach ($validator->errors()->all() as $message) {
                $this->error($message);
            }

            return self::FAILURE;
        }

        $user = new User(['name' => $name, 'email' => $email, 'password' => $password]);
        $user->forceFill(['role' => $role, 'is_active' => true])->save();

        $this->info("Akun {$role->label()} dibuat: {$email}");

        return self::SUCCESS;
    }
}
