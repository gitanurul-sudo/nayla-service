<?php

namespace Tests\Feature\Authentication;

use App\Modules\Users\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * Proteksi halaman staf berdasarkan role (SRS §9.3, §16.15, AT-04).
 * V1 hanya membatasi berdasarkan role (satu cabang). Isolasi per cabang
 * dikerjakan sebelum modul bisnis (docs/architecture/ADR-001-multi-cabang.md).
 */
class RoleAccessTest extends TestCase
{
    use RefreshDatabase;

    /**
     * @return array<string, array{string}>
     */
    public static function adminPages(): array
    {
        return array_map(fn ($uri) => [$uri], [
            'dashboard' => '/admin/dashboard',
            'pesanan' => '/admin/pesanan',
            'pelanggan' => '/admin/pelanggan',
            'laporan' => '/admin/laporan',
            'update-status' => '/admin/update-status',
            'konsultasi' => '/admin/konsultasi',
        ]);
    }

    /**
     * @return array<string, array{string}>
     */
    public static function teknisiPages(): array
    {
        return array_map(fn ($uri) => [$uri], [
            'dashboard' => '/teknisi/dashboard',
            'antrean' => '/teknisi/antrean',
            'riwayat' => '/teknisi/riwayat',
            'diagnosis' => '/teknisi/diagnosis',
        ]);
    }

    /**
     * @return array<string, array{string}>
     */
    public static function staffPages(): array
    {
        $pages = [];

        foreach (self::adminPages() as $key => $row) {
            $pages['admin '.$key] = $row;
        }

        foreach (self::teknisiPages() as $key => $row) {
            $pages['teknisi '.$key] = $row;
        }

        return $pages;
    }

    #[DataProvider('staffPages')]
    public function test_guest_is_redirected_to_login(string $uri): void
    {
        $this->get($uri)->assertRedirect(route('login'));
        $this->assertGuest();
    }

    #[DataProvider('adminPages')]
    public function test_admin_can_open_admin_pages(string $uri): void
    {
        $this->actingAs(User::factory()->admin()->create())->get($uri)->assertOk();
    }

    #[DataProvider('teknisiPages')]
    public function test_admin_is_forbidden_from_teknisi_pages(string $uri): void
    {
        $this->actingAs(User::factory()->admin()->create())->get($uri)->assertForbidden();
    }

    #[DataProvider('teknisiPages')]
    public function test_teknisi_can_open_teknisi_pages(string $uri): void
    {
        $this->actingAs(User::factory()->teknisi()->create())->get($uri)->assertOk();
    }

    #[DataProvider('adminPages')]
    public function test_teknisi_is_forbidden_from_admin_pages(string $uri): void
    {
        $this->actingAs(User::factory()->teknisi()->create())->get($uri)->assertForbidden();
    }

    public function test_account_deactivated_during_session_is_logged_out(): void
    {
        $admin = User::factory()->admin()->create();
        $this->actingAs($admin)->get('/admin/dashboard')->assertOk();

        $admin->forceFill(['is_active' => false])->save();

        $this->get('/admin/dashboard')
            ->assertRedirect(route('login'))
            ->assertSessionHasErrors('email');

        $this->assertGuest();
    }

    public function test_password_change_ends_existing_sessions(): void
    {
        $teknisi = User::factory()->teknisi()->create();

        $this->post('/login', ['email' => $teknisi->email, 'password' => 'password']);
        $this->get('/teknisi/dashboard')->assertOk();

        // Rotasi password akun Teknisi.
        $teknisi->forceFill(['password' => 'PasswordBaru12345'])->save();

        // Simulasikan request baru: user dimuat ulang dari database seperti pada HTTP sungguhan.
        $this->app['auth']->forgetGuards();

        $this->get('/teknisi/dashboard')->assertRedirect(route('login'));
        $this->assertGuest();
    }

    public function test_public_customer_pages_need_no_login(): void
    {
        foreach (['/', '/beranda', '/customer/dashboard', '/customer/konsultasi/sukses', '/login'] as $uri) {
            $this->get($uri)->assertOk();
        }

        $this->assertGuest();
    }
}
