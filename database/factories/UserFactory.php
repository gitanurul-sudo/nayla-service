<?php

namespace Database\Factories;

use App\Modules\Users\Enums\Role;
use App\Modules\Users\Models\User;
use App\Support\Branches\Branch;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

/**
 * Hanya untuk pengujian. Akun produksi dibuat melalui
 * `php artisan nayla:staff-create` (password diketik, tidak di-hardcode).
 *
 * @extends Factory<User>
 */
class UserFactory extends Factory
{
    protected $model = User::class;

    /**
     * The current password being used by the factory.
     */
    protected static ?string $password;

    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'name' => fake()->name(),
            'email' => fake()->unique()->safeEmail(),
            'email_verified_at' => now(),
            'password' => static::$password ??= Hash::make('password'),
            'remember_token' => Str::random(10),
            // Default role dengan hak paling sempit.
            'role' => Role::Teknisi,
            'is_active' => true,
            // Kondisi V1 yang realistis: akun staf terhubung ke cabang NS01
            // (dibuat oleh migration create_branches_table).
            'branch_id' => fn () => Branch::query()->where('code', 'NS01')->value('id'),
        ];
    }

    public function forBranch(Branch|int $branch): static
    {
        return $this->state(fn () => ['branch_id' => $branch instanceof Branch ? $branch->id : $branch]);
    }

    /**
     * Akun tanpa cabang (kondisi akun lama sebelum Migration C) — harus ditolak.
     */
    public function withoutBranch(): static
    {
        return $this->state(fn () => ['branch_id' => null]);
    }

    public function admin(): static
    {
        return $this->state(fn () => ['role' => Role::Admin]);
    }

    /** Slice 10: Owner tidak terikat cabang. */
    public function owner(): static
    {
        return $this->state(fn () => [
            'role' => Role::Owner,
            'branch_id' => null,
            // Slice 11A: Owner wajib 2FA; default factory sudah terpasang (pakai withoutTwoFactor()).
            'two_factor_secret' => self::TWO_FACTOR_TEST_SECRET,
            'two_factor_confirmed_at' => now(),
        ]);
    }

    /** Secret TOTP tetap untuk test (base32, 32 karakter). */
    public const TWO_FACTOR_TEST_SECRET = 'JBSWY3DPEHPK3PXPJBSWY3DPEHPK3PXP';

    public function withoutTwoFactor(): static
    {
        return $this->state(fn () => [
            'two_factor_secret' => null,
            'two_factor_recovery_codes' => null,
            'two_factor_confirmed_at' => null,
            'two_factor_last_step' => null,
        ]);
    }

    public function teknisi(): static
    {
        return $this->state(fn () => ['role' => Role::Teknisi]);
    }

    public function inactive(): static
    {
        return $this->state(fn () => ['is_active' => false]);
    }

    /**
     * Indicate that the model's email address should be unverified.
     */
    public function unverified(): static
    {
        return $this->state(fn (array $attributes) => [
            'email_verified_at' => null,
        ]);
    }
}
