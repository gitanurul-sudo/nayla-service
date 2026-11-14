<?php

namespace Tests\Feature\Authentication;

use App\Modules\Authentication\Requests\LoginRequest;
use App\Modules\Users\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

/**
 * Login/logout portal staf (SRS §9.3, §16.3, §16.15).
 * Memakai database nayla_service_test (dijaga Tests\TestCase).
 */
class LoginTest extends TestCase
{
    use RefreshDatabase;

    private const PASSWORD = 'password'; // nilai default UserFactory, hanya untuk pengujian

    public function test_admin_can_login_and_is_redirected_to_admin_dashboard(): void
    {
        $admin = User::factory()->admin()->create();

        $this->post('/login', ['email' => $admin->email, 'password' => self::PASSWORD])
            ->assertSessionHasNoErrors()
            ->assertRedirect(route('admin.dashboard'));

        $this->assertAuthenticatedAs($admin);
        $this->get(route('admin.dashboard'))->assertOk()->assertViewIs('admin.dashboard');
    }

    public function test_teknisi_can_login_and_is_redirected_to_teknisi_dashboard(): void
    {
        $teknisi = User::factory()->teknisi()->create();

        $this->post('/login', ['email' => $teknisi->email, 'password' => self::PASSWORD])
            ->assertSessionHasNoErrors()
            ->assertRedirect(route('teknisi.dashboard'));

        $this->assertAuthenticatedAs($teknisi);
        $this->get(route('teknisi.dashboard'))->assertOk()->assertViewIs('teknisi.dashboard');
    }

    public function test_wrong_password_is_rejected_without_authenticated_session(): void
    {
        $admin = User::factory()->admin()->create();

        $this->from('/login')
            ->post('/login', ['email' => $admin->email, 'password' => 'salah-sekali'])
            ->assertRedirect('/login')
            ->assertSessionHasErrors(['email' => 'Email atau password salah.']);

        $this->assertGuest();
        $this->assertFalse(session()->has(auth()->guard('web')->getName()));
        $this->get(route('admin.dashboard'))->assertRedirect(route('login'));
    }

    public function test_unknown_email_gets_the_same_message(): void
    {
        $this->post('/login', ['email' => 'tidak.ada@contoh.test', 'password' => 'apa-saja'])
            ->assertSessionHasErrors(['email' => 'Email atau password salah.']);

        $this->assertGuest();
    }

    public function test_inactive_account_cannot_login(): void
    {
        $user = User::factory()->admin()->inactive()->create();

        $this->post('/login', ['email' => $user->email, 'password' => self::PASSWORD])
            ->assertSessionHasErrors(['email' => 'Email atau password salah.']);

        $this->assertGuest();
    }

    public function test_role_cannot_be_chosen_from_the_login_form(): void
    {
        $teknisi = User::factory()->teknisi()->create();

        $this->post('/login', ['email' => $teknisi->email, 'password' => self::PASSWORD, 'role' => 'admin'])
            ->assertRedirect(route('teknisi.dashboard'));

        $this->get(route('admin.dashboard'))->assertForbidden();
    }

    public function test_login_form_has_no_role_field_and_posts_with_csrf(): void
    {
        $this->get('/login')
            ->assertOk()
            ->assertDontSee('name="role"', false)
            ->assertDontSee('id="loginRole"', false)
            ->assertSee('action="'.route('login.attempt').'"', false)
            ->assertSee('name="_token"', false);
    }

    public function test_email_is_case_insensitive(): void
    {
        $admin = User::factory()->admin()->create(['email' => 'admin@contoh.test']);

        $this->post('/login', ['email' => '  ADMIN@Contoh.test ', 'password' => self::PASSWORD])
            ->assertRedirect(route('admin.dashboard'));

        $this->assertAuthenticatedAs($admin);
    }

    public function test_login_is_throttled_after_too_many_failed_attempts(): void
    {
        $admin = User::factory()->admin()->create();

        for ($i = 0; $i < LoginRequest::MAX_ATTEMPTS; $i++) {
            $this->post('/login', ['email' => $admin->email, 'password' => 'salah-'.$i]);
        }

        // Password benar pun ditolak selama masa tunggu.
        $response = $this->post('/login', ['email' => $admin->email, 'password' => self::PASSWORD]);

        $response->assertSessionHasErrors('email');
        $this->assertStringContainsString('Terlalu banyak percobaan masuk', session('errors')->first('email'));
        $this->assertGuest();
    }

    public function test_guest_is_returned_to_the_requested_page_of_their_own_area(): void
    {
        $admin = User::factory()->admin()->create();

        $this->get('/admin/pesanan')->assertRedirect(route('login'));

        $this->post('/login', ['email' => $admin->email, 'password' => self::PASSWORD])
            ->assertRedirect('/admin/pesanan');
    }

    public function test_requested_page_of_another_area_is_ignored_after_login(): void
    {
        $teknisi = User::factory()->teknisi()->create();

        $this->get('/admin/pesanan')->assertRedirect(route('login'));

        $this->post('/login', ['email' => $teknisi->email, 'password' => self::PASSWORD])
            ->assertRedirect(route('teknisi.dashboard'));
    }

    public function test_logged_in_staff_visiting_login_goes_to_their_dashboard(): void
    {
        $this->actingAs(User::factory()->admin()->create())
            ->get('/login')->assertRedirect(route('admin.dashboard'));

        $this->actingAs(User::factory()->teknisi()->create())
            ->get('/login')->assertRedirect(route('teknisi.dashboard'));
    }

    public function test_logout_ends_the_session(): void
    {
        $admin = User::factory()->admin()->create();

        $this->post('/login', ['email' => $admin->email, 'password' => self::PASSWORD]);
        $this->assertAuthenticatedAs($admin);

        $this->post('/logout')->assertRedirect(url('/'));

        $this->assertGuest();
        $this->get('/')->assertOk()->assertViewIs('customer.home');
        $this->get(route('admin.dashboard'))->assertRedirect(route('login'));
    }

    public function test_logout_only_accepts_post(): void
    {
        $this->actingAs(User::factory()->admin()->create());

        $this->get('/logout')->assertStatus(405);
        $this->assertAuthenticated();
    }

    public function test_public_registration_is_closed(): void
    {
        $this->get('/register')->assertRedirect('/login');
        $this->post('/register', ['email' => 'baru@contoh.test'])->assertStatus(405);
        $this->get('/login')->assertDontSee('Daftar Sekarang');

        $this->assertDatabaseCount('users', 0);
    }

    public function test_customer_homepage_stays_public_for_guests_and_staff(): void
    {
        $this->get('/')->assertOk()->assertViewIs('customer.home');

        $this->actingAs(User::factory()->admin()->create())
            ->get('/')->assertOk()->assertViewIs('customer.home');
    }

    public function test_authentication_routes_are_not_duplicated(): void
    {
        $byUri = fn (string $uri) => collect(Route::getRoutes()->getRoutes())
            ->filter(fn ($route) => $route->uri() === $uri)
            ->map(fn ($route) => implode('|', $route->methods()).' '.$route->getName())
            ->values()
            ->all();

        $this->assertSame(['GET|HEAD login', 'POST login.attempt'], $byUri('login'));
        $this->assertSame(['POST logout'], $byUri('logout'));
        $this->assertSame(['GET|HEAD register'], $byUri('register'));
    }
}
