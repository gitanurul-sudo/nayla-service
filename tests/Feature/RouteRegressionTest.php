<?php

namespace Tests\Feature;

use App\Modules\Users\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Routing\Router;
use Illuminate\Support\Facades\Route;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * Menjamin URL, method, nama route, dan view yang ditampilkan tetap sama
 * sejak pemisahan route (Fase 1.1). Sejak Fase 1.2 halaman staf dibuka
 * sebagai pengguna dengan role yang sesuai; sejak Fase 2.1 pengguna tersebut
 * terhubung ke cabang NS01 yang nyata di database test (user dibuat dengan
 * make(), tidak disimpan).
 */
class RouteRegressionTest extends TestCase
{
    use RefreshDatabase;

    /**
     * [nama route, URI, view, role yang membuka halaman (null = guest)]
     *
     * @return array<string, array{string, string, string, ?string}>
     */
    public static function pages(): array
    {
        return [
            'customer.home' => ['customer.home', '/beranda', 'customer.home', null],
            'customer.dashboard' => ['customer.dashboard', '/customer/dashboard', 'customer.home', null],
            'customer.konsultasi.sukses' => ['customer.konsultasi.sukses', '/customer/konsultasi/sukses', 'customer.konsultasi-sukses', null],
            'login' => ['login', '/login', 'auth.login', null],
            'admin.dashboard' => ['admin.dashboard', '/admin/dashboard', 'admin.dashboard', 'admin'],
            'admin.pesanan' => ['admin.pesanan', '/admin/pesanan', 'admin.pesanan', 'admin'],
            'admin.pelanggan' => ['admin.pelanggan', '/admin/pelanggan', 'admin.pelanggan', 'admin'],
            'admin.laporan' => ['admin.laporan', '/admin/laporan', 'admin.laporan', 'admin'],
            'admin.audit' => ['admin.audit', '/admin/audit-log', 'admin.audit-log', 'admin'],
            'admin.konsultasi' => ['admin.konsultasi', '/admin/konsultasi', 'admin.konsultasi', 'admin'],
            'teknisi.dashboard' => ['teknisi.dashboard', '/teknisi/dashboard', 'teknisi.dashboard', 'teknisi'],
            'teknisi.antrean' => ['teknisi.antrean', '/teknisi/antrean', 'teknisi.antrean', 'teknisi'],
            'teknisi.riwayat' => ['teknisi.riwayat', '/teknisi/riwayat', 'teknisi.riwayat', 'teknisi'],
            'teknisi.diagnosis' => ['teknisi.diagnosis', '/teknisi/diagnosis', 'teknisi.diagnosis', 'teknisi'],
        ];
    }

    #[DataProvider('pages')]
    public function test_page_keeps_url_name_and_view(string $name, string $uri, string $view, ?string $role): void
    {
        $this->assertTrue(Route::has($name), "Route {$name} hilang.");
        $this->assertSame($uri, route($name, absolute: false));
        $this->assertSame(['GET', 'HEAD'], Route::getRoutes()->getByName($name)->methods());

        if ($role !== null) {
            $this->actingAs(User::factory()->{$role}()->make());
        }

        $this->get($uri)->assertOk()->assertViewIs($view);
    }

    public function test_old_update_status_url_redirects_permanently_to_orders(): void
    {
        $this->assertSame('/admin/update-status', route('admin.update-status', absolute: false));
        $this->actingAs(User::factory()->admin()->make());

        $this->get('/admin/update-status')->assertStatus(301)->assertRedirect('/admin/pesanan');
    }

    public function test_register_url_and_name_are_kept_but_redirect_to_login(): void
    {
        $this->assertSame('/register', route('register', absolute: false));
        $this->assertSame(['GET', 'HEAD'], Route::getRoutes()->getByName('register')->methods());

        $this->get('/register')->assertStatus(302)->assertRedirect('/login');
    }

    public function test_homepage_shows_customer_home_instead_of_pilih_akses(): void
    {
        $response = $this->get('/');

        $response->assertOk()
            ->assertViewIs('customer.home')
            ->assertSee('id="layanan"', false)
            ->assertSee('id="lokasi"', false)
            ->assertSee('id="konsultasi"', false)
            ->assertSee('id="cek-status"', false);

        $this->assertNotSame('pilih-akses', $response->original->name());
        $this->assertSame(['GET', 'HEAD'], Route::getRoutes()->match(request()->create('/'))->methods());

        // Konten sama persis dengan /beranda (abaikan token CSRF dan nonce CSP yang berubah tiap request).
        $strip = fn (string $html) => preg_replace('/(csrf-token" content="|name="_token" value="|nonce=")[^"]+/', '$1', $html);
        $this->assertSame($strip($this->get('/beranda')->getContent()), $strip($response->getContent()));
    }

    public function test_pilih_akses_route_name_is_retired(): void
    {
        $this->assertFalse(Route::has('pilih-akses'));
    }

    public function test_no_duplicate_route_uri_and_method(): void
    {
        $seen = [];

        foreach (Route::getRoutes() as $route) {
            foreach ($route->methods() as $method) {
                $key = $method.' '.$route->uri();

                $this->assertArrayNotHasKey($key, $seen, "Route duplikat: {$key}");
                $seen[$key] = true;
            }
        }
    }

    public function test_consultation_uri_splits_get_redirect_and_post_submit(): void
    {
        $routes = Route::getRoutes();

        $this->assertSame(['GET', 'HEAD'], $routes->getByName('customer.konsultasi')->methods());
        $this->assertSame(['POST'], $routes->getByName('customer.konsultasi.submit')->methods());
        $this->assertSame('customer.konsultasi', $routes->match(request()->create('/customer/konsultasi', 'GET'))->getName());
        $this->assertSame('customer.konsultasi.submit', $routes->match(request()->create('/customer/konsultasi', 'POST'))->getName());

        // Tiga redirect section lain tetap seperti baseline (Route::redirect = semua method).
        foreach (['customer.layanan', 'customer.lokasi', 'customer.status'] as $name) {
            $this->assertSame(Router::$verbs, $routes->getByName($name)->methods(), $name);
        }
    }

    /**
     * @return array<string, array{string, string, string}>
     */
    public static function sectionRedirects(): array
    {
        return [
            'customer.layanan' => ['customer.layanan', '/customer/layanan', '/#layanan'],
            'customer.lokasi' => ['customer.lokasi', '/customer/lokasi', '/#lokasi'],
            'customer.konsultasi' => ['customer.konsultasi', '/customer/konsultasi', '/#konsultasi'],
            'customer.status' => ['customer.status', '/customer/status', '/#cek-status'],
        ];
    }

    #[DataProvider('sectionRedirects')]
    public function test_section_redirect_is_unchanged(string $name, string $uri, string $target): void
    {
        $this->assertSame($uri, route($name, absolute: false));

        $this->get($uri)->assertStatus(302)->assertRedirect($target);
    }

    public function test_consultation_submit_route_is_unchanged(): void
    {
        $this->assertSame('/customer/konsultasi', route('customer.konsultasi.submit', absolute: false));

        $this->post('/customer/konsultasi', [
            'nama' => 'Pelanggan Uji',
            'whatsapp' => '081234567890',
            'model_hp' => 'Contoh HP',
            'keluhan' => 'Layar tidak menyala.',
            'persetujuan' => '1',
        ])->assertSessionHasNoErrors()->assertRedirect(route('customer.konsultasi.sukses'));
    }

    public function test_consultation_submit_still_validates_input(): void
    {
        $this->from('/beranda')
            ->post('/customer/konsultasi', ['whatsapp' => '12345'])
            ->assertRedirect('/beranda')
            ->assertSessionHasErrors(['nama', 'whatsapp', 'model_hp', 'keluhan', 'persetujuan']);
    }
}
