<?php

namespace Tests\Feature\Authentication;

use App\Modules\Users\Models\User;
use Illuminate\Foundation\Http\Middleware\ValidateCsrfToken;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

/**
 * Audit keamanan autentikasi (SRS §9.3, §16.15) untuk hal yang tidak
 * tercakup tes lain: CSRF benar-benar ditegakkan, regenerasi session,
 * dan algoritma hashing password.
 */
class AuthenticationSecurityTest extends TestCase
{
    use RefreshDatabase;

    /**
     * Laravel menonaktifkan pemeriksaan CSRF saat unit test. Untuk membuktikan
     * CSRF aktif di aplikasi, middleware dipasang ulang tanpa pengecualian itu.
     */
    private function enforceCsrf(): void
    {
        $this->app->singleton(ValidateCsrfToken::class, fn ($app) => new class($app, $app['encrypter']) extends ValidateCsrfToken
        {
            protected function runningUnitTests()
            {
                return false;
            }
        });
    }

    public function test_csrf_is_enforced_on_login(): void
    {
        $this->enforceCsrf();
        $admin = User::factory()->admin()->create();

        $this->post('/login', ['email' => $admin->email, 'password' => 'password'])->assertStatus(419);
        $this->assertGuest();
    }

    public function test_csrf_is_enforced_on_logout(): void
    {
        $this->enforceCsrf();
        $this->actingAs(User::factory()->admin()->create());

        $this->post('/logout')->assertStatus(419);
        $this->assertAuthenticated();
    }

    public function test_login_and_logout_forms_carry_csrf_token(): void
    {
        $this->get('/login')->assertSee('name="_token"', false);

        $this->actingAs(User::factory()->admin()->make())
            ->get('/admin/dashboard')
            ->assertSee('class="staff-logout-form">', false)
            ->assertSee('name="_token"', false);
    }

    public function test_session_id_is_regenerated_after_successful_login(): void
    {
        $admin = User::factory()->admin()->create();
        $cookie = config('session.cookie');

        $this->get('/login');
        $before = session()->getId();

        // Kontrol: login gagal dengan session yang sama tidak mengganti ID.
        $this->withCookie($cookie, $before)->post('/login', ['email' => $admin->email, 'password' => 'salah']);
        $this->assertSame($before, session()->getId(), 'Session yang sama harus dipakai ulang (kontrol pengujian).');

        // Login berhasil mengganti ID session (mencegah session fixation).
        $this->withCookie($cookie, $before)->post('/login', ['email' => $admin->email, 'password' => 'password'])
            ->assertRedirect(route('admin.dashboard'));
        $this->assertNotSame($before, session()->getId());
    }

    public function test_passwords_are_stored_as_bcrypt_hashes(): void
    {
        $user = User::factory()->create(['password' => 'KataSandiUji2026']);
        $stored = $user->getRawOriginal('password');

        $this->assertNotSame('KataSandiUji2026', $stored);
        $this->assertSame('bcrypt', Hash::info($stored)['algoName']);
        $this->assertTrue(Hash::check('KataSandiUji2026', $stored));
    }

    public function test_login_route_has_rate_limiting_and_staff_routes_use_backend_middleware(): void
    {
        $routes = Route::getRoutes();

        $this->assertContains('throttle:20,1', $routes->getByName('login.attempt')->gatherMiddleware());

        foreach (['admin.dashboard' => 'role:admin', 'teknisi.dashboard' => 'role:teknisi'] as $name => $role) {
            $middleware = $routes->getByName($name)->gatherMiddleware();
            $this->assertContains('auth', $middleware);
            $this->assertContains($role, $middleware);
        }

        $this->assertNull($routes->getRoutesByMethod()['POST']['register'] ?? null, 'Tidak boleh ada POST /register.');
    }
}
