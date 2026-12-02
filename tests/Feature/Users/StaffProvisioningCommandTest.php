<?php

namespace Tests\Feature\Users;

use App\Modules\Users\Enums\Role;
use App\Modules\Users\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/**
 * Provisioning akun staf tanpa password hardcoded (SRS §16.3, §16.15).
 */
class StaffProvisioningCommandTest extends TestCase
{
    use RefreshDatabase;

    private const STRONG = 'UjiProvisioning2026';

    private function create(string $role, string $email, string $password = self::STRONG, ?string $confirm = null)
    {
        return $this->artisan('nayla:staff-create', ['--role' => $role, '--name' => 'Staf Uji', '--email' => $email])
            ->expectsQuestion('Password (tidak ditampilkan)', $password)
            ->expectsQuestion('Ulangi password', $confirm ?? $password);
    }

    public function test_creates_admin_with_hashed_password_and_lowercase_email(): void
    {
        $this->create('admin', 'Admin.Satu@Contoh.test')
            ->doesntExpectOutputToContain(self::STRONG)
            ->assertSuccessful();

        $user = User::firstOrFail();

        $this->assertSame('admin.satu@contoh.test', $user->email);
        $this->assertSame(Role::Admin, $user->role);
        $this->assertTrue($user->is_active);
        $this->assertNotSame(self::STRONG, $user->getAuthPassword());
        $this->assertTrue(Hash::check(self::STRONG, $user->getAuthPassword()));
    }

    public function test_provisioned_account_can_login(): void
    {
        $this->create('teknisi', 'teknisi@contoh.test')->assertSuccessful();

        $this->post('/login', ['email' => 'teknisi@contoh.test', 'password' => self::STRONG])
            ->assertRedirect(route('teknisi.dashboard'));
    }

    public function test_v1_provisioning_one_admin_and_one_teknisi(): void
    {
        $this->create('admin', 'admin@contoh.test')->doesntExpectOutputToContain('Catatan')->assertSuccessful();
        $this->create('teknisi', 'teknisi@contoh.test')->doesntExpectOutputToContain('Catatan')->assertSuccessful();

        $this->assertSame(1, User::where('role', Role::Admin->value)->count());
        $this->assertSame(1, User::where('role', Role::Teknisi->value)->count());
    }

    public function test_number_of_teknisi_accounts_is_not_limited(): void
    {
        // Persiapan multi-cabang: tiap cabang akan memiliki akun Teknisi sendiri.
        $this->create('teknisi', 'teknisi1@contoh.test')->assertSuccessful();
        $this->create('teknisi', 'teknisi2@contoh.test')
            ->expectsOutputToContain('sudah ada 1 akun Teknisi')
            ->assertSuccessful();

        $this->assertSame(2, User::where('role', Role::Teknisi->value)->count());
    }

    public function test_multiple_admin_accounts_are_allowed(): void
    {
        $this->create('admin', 'admin1@contoh.test')->assertSuccessful();
        $this->create('admin', 'admin2@contoh.test')->assertSuccessful();

        $this->assertSame(2, User::where('role', Role::Admin->value)->count());
    }

    public function test_users_table_only_has_unique_email_not_unique_role(): void
    {
        $unique = collect(Schema::getIndexes('users'))
            ->filter(fn (array $index) => $index['unique'] && ! $index['primary'])
            ->map(fn (array $index) => $index['columns'])
            ->values()
            ->all();

        $this->assertSame([['email']], $unique);
    }

    public function test_rejects_weak_password(): void
    {
        $this->create('admin', 'admin@contoh.test', 'pendek1')->assertFailed();

        $this->assertDatabaseCount('users', 0);
    }

    public function test_rejects_mismatched_confirmation(): void
    {
        $this->create('admin', 'admin@contoh.test', self::STRONG, 'Berbeda2026Sekali')->assertFailed();

        $this->assertDatabaseCount('users', 0);
    }

    public function test_rejects_duplicate_email_and_invalid_role(): void
    {
        $this->create('admin', 'admin@contoh.test')->assertSuccessful();
        $this->create('admin', 'ADMIN@contoh.test')->assertFailed();

        $this->artisan('nayla:staff-create', ['--role' => 'kasir', '--name' => 'X', '--email' => 'x@contoh.test'])
            ->assertFailed();

        $this->assertDatabaseCount('users', 1);
    }

    public function test_resets_password_without_printing_it(): void
    {
        $this->create('teknisi', 'teknisi@contoh.test')->assertSuccessful();

        $this->artisan('nayla:staff-password', ['email' => 'teknisi@contoh.test'])
            ->expectsQuestion('Password baru (tidak ditampilkan)', 'RotasiPassword2026')
            ->expectsQuestion('Ulangi password baru', 'RotasiPassword2026')
            ->doesntExpectOutputToContain('RotasiPassword2026')
            ->assertSuccessful();

        $this->assertTrue(Hash::check('RotasiPassword2026', User::firstOrFail()->getAuthPassword()));
    }

    public function test_database_seeder_creates_no_default_accounts(): void
    {
        $this->seed(DatabaseSeeder::class);

        $this->assertDatabaseCount('users', 0);
    }
}
