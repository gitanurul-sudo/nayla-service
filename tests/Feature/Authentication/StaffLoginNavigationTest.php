<?php

namespace Tests\Feature\Authentication;

use App\Modules\Users\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

/**
 * Keputusan UX: akses Login Staff TIDAK ditampilkan di website publik.
 * /login tetap aktif dan dibuka langsung (bookmark) oleh Admin dan Teknisi.
 * Memakai database nayla_service_test (dijaga Tests\TestCase).
 */
class StaffLoginNavigationTest extends TestCase
{
    use RefreshDatabase;

    private const PASSWORD = 'password'; // nilai default UserFactory, hanya untuk pengujian

    private function assertHomepageHasNoStaffAccess(): void
    {
        $response = $this->get('/');

        $response->assertOk()->assertViewIs('customer.home');

        $html = $response->getContent();

        $this->assertStringNotContainsString('Login Staff', $html);
        $this->assertDoesNotMatchRegularExpression('#href="[^"]*/(login|register|admin|teknisi)(/|"|\?)#', $html,
            'Homepage tidak boleh menautkan ke halaman staf.');
    }

    public function test_homepage_is_fully_public_without_staff_login_access(): void
    {
        $this->assertHomepageHasNoStaffAccess();
        $this->assertGuest();
    }

    public function test_login_portal_stays_reachable_by_direct_url(): void
    {
        $this->get('/login')
            ->assertOk()
            ->assertViewIs('auth.login')
            ->assertDontSee('name="role"', false)
            ->assertDontSee('Daftar Sekarang');
    }

    public function test_pages_have_the_brand_favicon(): void
    {
        foreach (['/', '/login'] as $page) {
            $this->get($page)->assertOk()
                ->assertSee('href="'.asset('favicon.svg').'"', false)
                ->assertSee('href="'.asset('apple-touch-icon.png').'"', false);
        }
        $this->assertGreaterThan(0, filesize(public_path('favicon.ico')));
    }

    public function test_login_page_back_button_returns_to_customer_homepage(): void
    {
        $html = $this->get('/login')->assertOk()->getContent();

        $this->assertMatchesRegularExpression(
            '#<a href="'.preg_quote(url('/'), '#').'" class="customer-link">\s*<i data-lucide="house"></i>\s*Kembali ke Beranda\s*</a>#',
            $html,
        );
        $this->assertStringNotContainsString('Pilihan Akses', $html);

        // Tujuan tombol adalah homepage Customer, bukan halaman pilih-akses.
        $this->get('/')->assertOk()->assertViewIs('customer.home');
        $this->assertFalse(Route::has('pilih-akses'));
    }

    public function test_admin_full_cycle(): void
    {
        $admin = User::factory()->admin()->create();

        $this->post('/login', ['email' => $admin->email, 'password' => self::PASSWORD])
            ->assertRedirect(route('admin.dashboard'));
        $this->assertAuthenticatedAs($admin);

        $this->get('/admin/dashboard')->assertOk()->assertViewIs('admin.dashboard');
        $this->get('/teknisi/dashboard')->assertForbidden();
        $this->get('/login')->assertRedirect(route('admin.dashboard'));

        $this->assertLogoutReturnsToPublicHomepage('/admin/dashboard');
    }

    public function test_teknisi_full_cycle(): void
    {
        $teknisi = User::factory()->teknisi()->create();

        $this->post('/login', ['email' => $teknisi->email, 'password' => self::PASSWORD])
            ->assertRedirect(route('teknisi.dashboard'));
        $this->assertAuthenticatedAs($teknisi);

        $this->get('/teknisi/dashboard')->assertOk()->assertViewIs('teknisi.dashboard');
        $this->get('/admin/dashboard')->assertForbidden();
        $this->get('/login')->assertRedirect(route('teknisi.dashboard'));

        $this->assertLogoutReturnsToPublicHomepage('/teknisi/dashboard');
    }

    public function test_guest_cannot_open_staff_dashboards(): void
    {
        $this->get('/admin/dashboard')->assertRedirect(route('login'));
        $this->get('/teknisi/dashboard')->assertRedirect(route('login'));
        $this->assertGuest();
    }

    private function assertLogoutReturnsToPublicHomepage(string $dashboard): void
    {
        $this->post(route('logout'))->assertRedirect(url('/'));
        $this->assertGuest();

        // Session berakhir: dashboard tidak bisa dibuka lagi.
        $this->get($dashboard)->assertRedirect(route('login'));

        // Homepage tetap publik tanpa akses staf; portal tetap bisa dibuka lewat URL langsung.
        $this->assertHomepageHasNoStaffAccess();
        $this->get('/login')->assertOk()->assertViewIs('auth.login');
    }
}
