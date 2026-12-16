<?php

namespace App\Modules\Users\Services;

use App\Modules\Users\Enums\Role;
use App\Modules\Users\Models\User;
use App\Modules\Users\Queries\ActiveSessions;
use App\Support\Audit\SecurityAudit;
use App\Support\Branches\Branch;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Kelola akun toko oleh Owner (Slice 10B; keputusan 1a 2a 3a 5a). Akun toko dipakai bersama
 * (1 Admin + 1 Teknisi per toko), jadi tanpa fitur pindah cabang.
 *
 * - Buat / reset password: password sementara acak, dikembalikan SEKALI ke pemanggil (tidak
 *   disimpan polos, tidak di-flash, tidak di-log) dan wajib diganti saat login berikutnya.
 *   Reset mengganti hash → sesi lama akun itu berakhir (auth.session).
 * - Nonaktifkan: Admin aktif terakhir di toko yang aktif tidak boleh dinonaktifkan.
 * - Akun Owner tidak dikelola dari sini (tidak bisa terkunci dari web).
 */
class StoreAccountService
{
    public const TEMP_PASSWORD_LENGTH = 14;

    public function __construct(private readonly SecurityAudit $audit) {}

    /**
     * @param  array{name: string, email: string, role: string, branch: string}  $data
     * @return array{0: User, 1: string}
     */
    public function create(array $data, User $owner): array
    {
        $branch = Branch::query()->where('code', $data['branch'])->firstOrFail();
        $role = Role::from($data['role']);
        if ($role === Role::Owner) {
            throw ValidationException::withMessages(['role' => 'Akun Owner hanya dibuat lewat artisan.']);
        }

        $password = $this->temporaryPassword();
        $user = new User(['name' => trim($data['name']), 'email' => Str::lower(trim($data['email'])), 'password' => $password]);
        $user->forceFill(['role' => $role, 'is_active' => true, 'branch_id' => $branch->id, 'must_change_password' => true])->save();

        $this->audit->record('account.created', 'user', (int) $user->id, (int) $branch->id, $owner);

        return [$user, $password];
    }

    public function resetPassword(User $account, User $owner): string
    {
        $this->assertStoreAccount($account);
        $password = $this->temporaryPassword();
        $account->forceFill(['password' => $password, 'must_change_password' => true, 'remember_token' => Str::random(60)])->save();

        $this->audit->record('account.password_reset', 'user', (int) $account->id, $account->branch_id, $owner);

        return $password;
    }

    public function setActive(User $account, bool $active, User $owner): void
    {
        $this->assertStoreAccount($account);

        DB::transaction(function () use ($account, $active, $owner) {
            $account = User::query()->whereKey($account->getKey())->lockForUpdate()->firstOrFail();
            if ($account->is_active === $active) {
                return;
            }

            if (! $active && $account->role === Role::Admin) {
                $branch = Branch::query()->find($account->branch_id);
                $otherAdmins = User::query()->where('branch_id', $account->branch_id)->where('role', Role::Admin)
                    ->where('is_active', true)->whereKeyNot($account->getKey())->lockForUpdate()->count();
                if ($branch?->is_active && $otherAdmins === 0) {
                    throw ValidationException::withMessages(['account' => "Ini Admin aktif terakhir di {$branch->code}. Buat Admin lain dulu, atau nonaktifkan tokonya."]);
                }
            }

            $account->forceFill(['is_active' => $active, 'remember_token' => Str::random(60)])->save();
            $this->audit->record($active ? 'account.activated' : 'account.deactivated', 'user', (int) $account->id, $account->branch_id, $owner);
        });
    }

    /**
     * Keluarkan satu perangkat akun toko. Kunci "Ingat saya" akun ini ikut diganti, kalau tidak
     * perangkat itu langsung masuk lagi lewat cookie. Perangkat lain tetap masuk selama sesinya
     * aktif, lalu login sekali lagi dengan password yang sama.
     */
    public function endSession(User $account, string $handle, User $owner, ActiveSessions $sessions): bool
    {
        $this->assertStoreAccount($account);
        if (! $sessions->endByHandle((int) $account->id, $handle)) {
            return false;
        }

        $account->forceFill(['remember_token' => Str::random(60)])->save();
        $this->audit->record('account.session_ended', 'user', (int) $account->id, $account->branch_id, $owner);

        return true;
    }

    private function assertStoreAccount(User $account): void
    {
        abort_if($account->role === Role::Owner, 404);
    }

    /** Acak, huruf + angka, tanpa karakter mirip (0/O, 1/l/I) agar mudah didiktekan. */
    private function temporaryPassword(): string
    {
        $alphabet = 'abcdefghjkmnpqrstuvwxyzABCDEFGHJKLMNPQRSTUVWXYZ23456789';
        do {
            $password = '';
            for ($i = 0; $i < self::TEMP_PASSWORD_LENGTH; $i++) {
                $password .= $alphabet[random_int(0, strlen($alphabet) - 1)];
            }
        } while (! preg_match('/[A-Za-z]/', $password) || ! preg_match('/\d/', $password));

        return $password;
    }
}
