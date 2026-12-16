<?php

namespace Tests\Feature\Authentication;

use App\Modules\Users\Models\User;
use App\Support\Audit\AuditLog;
use App\Support\Branches\Branch;
use Database\Factories\UserFactory;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PragmaRX\Google2FA\Google2FA;
use Tests\TestCase;

/**
 * Slice 11A — 2FA TOTP Owner (keputusan 1b 2a 3a) + header keamanan (5a).
 */
class TwoFactorTest extends TestCase
{
    use RefreshDatabase;

    private function otp(string $secret, int $offsetSteps = 0): string
    {
        $google2fa = new Google2FA;

        return $google2fa->oathTotp($secret, $google2fa->getTimestamp() + $offsetSteps);
    }

    private function recoveryCodesFrom(string $html): array
    {
        preg_match_all('/<li><code>([A-Z0-9]{5}-[A-Z0-9]{5})<\/code><\/li>/', $html, $m);

        return $m[1];
    }

    public function test_owner_without_two_factor_must_set_it_up_and_gets_recovery_codes_once(): void
    {
        $owner = User::factory()->owner()->withoutTwoFactor()->create();

        $this->actingAs($owner)->get('/owner/dashboard')->assertRedirect(route('two-factor.setup'));

        $this->get(route('two-factor.setup'))->assertOk()->assertSee('<svg', false);
        $secret = $owner->fresh()->two_factor_secret;
        $this->assertNotNull($secret);
        $this->assertNull($owner->fresh()->two_factor_confirmed_at);
        // Refresh halaman tidak mengganti QR yang mungkin sudah di-scan.
        $this->get(route('two-factor.setup'))->assertOk();
        $this->assertSame($secret, $owner->fresh()->two_factor_secret);

        $this->post(route('two-factor.confirm'), ['code' => '000000'])->assertSessionHasErrors('code');

        $response = $this->post(route('two-factor.confirm'), ['code' => $this->otp($secret)]);
        $response->assertOk();
        $this->assertStringContainsString('no-store', (string) $response->headers->get('Cache-Control'));
        $codes = $this->recoveryCodesFrom($response->getContent());
        $this->assertCount(8, $codes);

        $fresh = $owner->fresh();
        $this->assertTrue($fresh->hasTwoFactorEnabled());
        // Disimpan sebagai hash terenkripsi, bukan kode polos.
        $raw = (string) $fresh->getRawOriginal('two_factor_recovery_codes').(string) $fresh->getRawOriginal('two_factor_secret');
        foreach ($codes as $code) {
            $this->assertStringNotContainsString($code, $raw);
            $this->assertStringNotContainsString($code, json_encode($fresh->two_factor_recovery_codes));
        }
        $this->assertStringNotContainsString($secret, $raw);
        $this->assertSame(1, AuditLog::query()->where('action', 'account.two_factor_enabled')->count());

        $this->get('/owner/dashboard')->assertOk();
    }

    public function test_owner_login_needs_code_and_code_cannot_be_replayed(): void
    {
        $owner = User::factory()->owner()->create(['email' => 'owner@nayla.test']);

        $this->post('/login', ['email' => 'owner@nayla.test', 'password' => 'password'])
            ->assertRedirect(route('two-factor.challenge'));
        $this->assertGuest();
        $this->get('/owner/dashboard')->assertRedirect(route('login'));

        $this->get(route('two-factor.challenge'))->assertOk();
        $this->post(route('two-factor.verify'), ['code' => '111111'])->assertSessionHasErrors('code');
        $this->assertGuest();

        $code = $this->otp(UserFactory::TWO_FACTOR_TEST_SECRET);
        $this->post(route('two-factor.verify'), ['code' => $code])->assertRedirect('/owner/dashboard');
        $this->assertAuthenticatedAs($owner);

        // Login lagi dengan kode yang sama -> ditolak (anti replay).
        $this->post('/logout');
        $this->post('/login', ['email' => 'owner@nayla.test', 'password' => 'password']);
        $this->post(route('two-factor.verify'), ['code' => $code])->assertSessionHasErrors('code');
        $this->assertGuest();
    }

    public function test_recovery_code_works_once_and_wrong_codes_are_throttled(): void
    {
        $owner = User::factory()->owner()->create(['email' => 'owner@nayla.test']);
        $this->actingAs($owner)
            ->post(route('owner.keamanan.kode'), ['current_password' => 'salah'])
            ->assertSessionHasErrors('current_password');
        $codes = $this->recoveryCodesFrom(
            $this->post(route('owner.keamanan.kode'), ['current_password' => 'password'])->assertOk()->getContent()
        );
        $this->assertCount(8, $codes);
        $this->post('/logout');

        $this->post('/login', ['email' => 'owner@nayla.test', 'password' => 'password']);
        $this->post(route('two-factor.verify'), ['recovery_code' => strtolower($codes[0])])->assertRedirect('/owner/dashboard');
        $this->assertAuthenticatedAs($owner);
        $this->assertSame(7, count($owner->fresh()->two_factor_recovery_codes));
        $this->assertSame(1, AuditLog::query()->where('action', 'account.two_factor_recovery_used')->count());
        $this->post('/logout');

        $this->post('/login', ['email' => 'owner@nayla.test', 'password' => 'password']);
        $this->post(route('two-factor.verify'), ['recovery_code' => $codes[0]])->assertSessionHasErrors('recovery_code');

        for ($i = 0; $i < 4; $i++) {
            $this->post(route('two-factor.verify'), ['code' => '999999']);
        }
        // Batas tercapai: kode benar pun ditahan sampai jeda selesai.
        $this->post(route('two-factor.verify'), ['code' => $this->otp(UserFactory::TWO_FACTOR_TEST_SECRET)])
            ->assertSessionHasErrors('code');
        $this->assertGuest();
    }

    public function test_pending_challenge_expires_and_admin_login_is_unchanged(): void
    {
        User::factory()->owner()->create(['email' => 'owner@nayla.test']);
        $this->post('/login', ['email' => 'owner@nayla.test', 'password' => 'password']);

        $this->travel(6)->minutes();
        $this->post(route('two-factor.verify'), ['code' => $this->otp(UserFactory::TWO_FACTOR_TEST_SECRET)])
            ->assertRedirect(route('login'));
        $this->assertGuest();
        $this->travelBack();

        $branch = Branch::factory()->create();
        $admin = User::factory()->admin()->for($branch)->create(['email' => 'admin@nayla.test']);
        $this->post('/login', ['email' => 'admin@nayla.test', 'password' => 'password'])
            ->assertRedirect(route('admin.dashboard'));
        $this->assertAuthenticatedAs($admin);

        // Tanpa sesi verifikasi -> kembali ke login.
        $this->post('/logout');
        $this->get(route('two-factor.challenge'))->assertRedirect(route('login'));
    }

    public function test_reset_command_turns_off_two_factor(): void
    {
        $owner = User::factory()->owner()->create(['email' => 'owner@nayla.test']);

        $this->artisan('nayla:two-factor-reset', ['email' => 'owner@nayla.test'])
            ->expectsConfirmation('Matikan 2FA untuk owner@nayla.test?', 'yes')
            ->assertSuccessful();

        $this->assertFalse($owner->fresh()->hasTwoFactorEnabled());
        $this->assertSame(1, AuditLog::query()->where('action', 'account.two_factor_reset')->count());
        $this->actingAs($owner->fresh())->get('/owner/dashboard')->assertRedirect(route('two-factor.setup'));
    }

    public function test_security_headers_are_sent(): void
    {
        $response = $this->get('/login');

        $response->assertHeader('X-Frame-Options', 'DENY')
            ->assertHeader('X-Content-Type-Options', 'nosniff')
            ->assertHeader('Referrer-Policy', 'strict-origin-when-cross-origin')
            ->assertHeader('Cross-Origin-Opener-Policy', 'same-origin');
        $this->assertStringContainsString('camera=()', (string) $response->headers->get('Permissions-Policy'));
        $response->assertHeaderMissing('Strict-Transport-Security');
        $response->assertHeaderMissing('X-Robots-Tag');
    }

    public function test_staging_asks_search_engines_not_to_index(): void
    {
        $this->app['env'] = 'staging';

        $this->get('/')->assertHeader('X-Robots-Tag', 'noindex, nofollow');
        $this->get('/login')->assertHeader('X-Robots-Tag', 'noindex, nofollow');
    }

    public function test_owner_resets_two_factor_with_password_and_current_code(): void
    {
        $owner = User::factory()->owner()->create();
        $this->actingAs($owner);
        $this->get(route('owner.keamanan'))->assertOk()->assertSee('Atur ulang 2FA');

        // Password benar tapi kode salah → ditolak, 2FA tetap.
        $this->from(route('owner.keamanan'))->post(route('owner.keamanan.reset'), ['current_password' => 'password', 'code' => '000000'])
            ->assertRedirect(route('owner.keamanan'))->assertSessionHasErrorsIn('reset', 'code');
        $this->assertNotNull($owner->fresh()->two_factor_secret);

        $this->from(route('owner.keamanan'))->post(route('owner.keamanan.reset'), [
            'current_password' => 'salah', 'code' => (new Google2FA)->getCurrentOtp(UserFactory::TWO_FACTOR_TEST_SECRET),
        ])->assertSessionHasErrorsIn('reset', 'current_password');

        $this->post(route('owner.keamanan.reset'), [
            'current_password' => 'password', 'code' => (new Google2FA)->getCurrentOtp(UserFactory::TWO_FACTOR_TEST_SECRET),
        ])->assertRedirect(route('two-factor.setup'));

        $fresh = $owner->fresh();
        $this->assertNull($fresh->two_factor_secret);
        $this->assertNull($fresh->two_factor_confirmed_at);
        $this->assertTrue(AuditLog::query()->where('action', 'account.two_factor_reset')->where('user_id', $owner->id)->exists());

        // QR baru tampil; halaman Owner lain dialihkan ke pemasangan sampai 2FA terpasang lagi.
        $this->get(route('two-factor.setup'))->assertOk()->assertSee('<svg', false);
        $this->get(route('owner.dashboard'))->assertRedirect(route('two-factor.setup'));
    }
}
