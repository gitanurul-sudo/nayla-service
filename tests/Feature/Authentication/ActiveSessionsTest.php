<?php

namespace Tests\Feature\Authentication;

use App\Modules\Users\Models\User;
use App\Modules\Users\Queries\ActiveSessions;
use App\Support\Audit\AuditLog;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

/** Halaman Keamanan Owner: daftar perangkat yang login + keluarkan perangkat lain. */
class ActiveSessionsTest extends TestCase
{
    use RefreshDatabase;

    private const ANDROID = 'Mozilla/5.0 (Linux; Android 14; SM-A546E) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/131.0.0.0 Mobile Safari/537.36';

    private const WINDOWS_EDGE = 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/131.0.0.0 Safari/537.36 Edg/131.0.0.0';

    protected function setUp(): void
    {
        parent::setUp();
        config(['session.driver' => 'database']);
    }

    private function addSession(User $user, string $id, string $agent, string $ip, int $minutesAgo = 1): void
    {
        DB::table('sessions')->insert([
            'id' => $id, 'user_id' => $user->id, 'ip_address' => $ip, 'user_agent' => $agent,
            'payload' => base64_encode('rahasia-payload'), 'last_activity' => now()->subMinutes($minutesAgo)->getTimestamp(),
        ]);
    }

    public function test_device_names_are_readable(): void
    {
        $this->assertSame('Chrome · Android', ActiveSessions::describe(self::ANDROID));
        $this->assertSame('Edge · Windows', ActiveSessions::describe(self::WINDOWS_EDGE));
        $this->assertSame('Safari · iPhone', ActiveSessions::describe('Mozilla/5.0 (iPhone; CPU iPhone OS 18_1 like Mac OS X) AppleWebKit/605.1.15 (KHTML, like Gecko) Version/18.1 Mobile/15E148 Safari/604.1'));
        $this->assertSame('Perangkat tidak dikenal', ActiveSessions::describe(''));
    }

    public function test_owner_sees_only_own_recent_devices(): void
    {
        $owner = User::factory()->owner()->create();
        $other = User::factory()->owner()->create();
        $this->addSession($owner, str_repeat('a', 40), self::ANDROID, '10.0.0.7');
        $this->addSession($owner, str_repeat('b', 40), self::WINDOWS_EDGE, '10.0.0.8', minutesAgo: 60 * 24);
        $this->addSession($other, str_repeat('c', 40), self::WINDOWS_EDGE, '10.0.0.9');

        $this->actingAs($owner)->get(route('owner.keamanan'))
            ->assertOk()
            ->assertSee('Perangkat yang sedang login')
            ->assertSee('Chrome · Android')
            ->assertSee('10.0.0.7')
            ->assertDontSee('10.0.0.8')   // sudah lewat batas sesi
            ->assertDontSee('10.0.0.9')   // akun lain
            ->assertDontSee('rahasia-payload');
    }

    public function test_ending_other_devices_needs_the_password(): void
    {
        $owner = User::factory()->owner()->create();
        $this->addSession($owner, str_repeat('a', 40), self::ANDROID, '10.0.0.7');
        $this->actingAs($owner);

        $this->from(route('owner.keamanan'))->post(route('owner.keamanan.sesi'), ['current_password' => 'salah'])
            ->assertRedirect(route('owner.keamanan'))
            ->assertSessionHasErrorsIn('sessions', 'current_password');
        $this->assertTrue(DB::table('sessions')->where('id', str_repeat('a', 40))->exists());

        $hash = $owner->fresh()->password;
        $this->post(route('owner.keamanan.sesi'), ['current_password' => 'password'])
            ->assertRedirect(route('owner.keamanan'))
            ->assertSessionHas('status');

        $this->assertSame(0, DB::table('sessions')->where('user_id', $owner->id)->where('id', str_repeat('a', 40))->count());
        $this->assertNotSame($hash, $owner->fresh()->password);          // sesi lain diputus auth.session
        $this->assertTrue(Hash::check('password', $owner->fresh()->password));
        $this->assertTrue(AuditLog::query()->where('action', 'account.other_sessions_ended')->exists());
    }

    public function test_store_accounts_cannot_open_it(): void
    {
        $this->actingAs(User::factory()->admin()->create())
            ->post(route('owner.keamanan.sesi'), ['current_password' => 'password'])
            ->assertForbidden();
    }

    public function test_owner_sees_store_account_devices_and_ends_one(): void
    {
        $owner = User::factory()->owner()->create();
        $admin = User::factory()->admin()->create(['email' => 'admin.itc@nayla.test', 'remember_token' => 'token-lama']);
        $this->addSession($admin, str_repeat('a', 40), self::ANDROID, '10.0.0.7');
        $this->addSession($admin, str_repeat('b', 40), self::WINDOWS_EDGE, '10.0.0.8');

        $html = $this->actingAs($owner)->get(route('owner.akun'))
            ->assertOk()
            ->assertSee('Chrome · Android')
            ->assertSee('Edge · Windows')
            ->getContent();
        $this->assertStringNotContainsString(str_repeat('a', 40), $html);   // ID sesi tidak pernah dikirim

        $handle = ActiveSessions::handle(str_repeat('a', 40));
        $this->post(route('owner.akun.perangkat', $admin), ['device' => $handle])
            ->assertRedirect(route('owner.akun'))
            ->assertSessionHas('status');

        $this->assertFalse(DB::table('sessions')->where('id', str_repeat('a', 40))->exists());
        $this->assertTrue(DB::table('sessions')->where('id', str_repeat('b', 40))->exists());
        $this->assertNotSame('token-lama', $admin->fresh()->remember_token);   // cookie "Ingat saya" tidak bisa masuk lagi
        $this->assertTrue(AuditLog::query()->where('action', 'account.session_ended')->exists());
    }

    public function test_device_handle_cannot_reach_another_account_or_the_owner(): void
    {
        $owner = User::factory()->owner()->create();
        $admin = User::factory()->admin()->create();
        $teknisi = User::factory()->teknisi()->create();
        $this->addSession($teknisi, str_repeat('t', 40), self::ANDROID, '10.0.0.7');
        $this->actingAs($owner);

        // Handle sesi teknisi dikirim lewat akun admin → tidak ditemukan, sesi teknisi tetap.
        $this->post(route('owner.akun.perangkat', $admin), ['device' => ActiveSessions::handle(str_repeat('t', 40))])
            ->assertSessionHas('status', 'Perangkat itu sudah tidak login.');
        $this->assertTrue(DB::table('sessions')->where('id', str_repeat('t', 40))->exists());

        $this->post(route('owner.akun.perangkat', $owner), ['device' => str_repeat('0', 32)])->assertNotFound();
        $this->post(route('owner.akun.perangkat', $admin), ['device' => 'bukan-handle'])->assertSessionHasErrors('device');

        $this->actingAs($admin)->post(route('owner.akun.perangkat', $teknisi), ['device' => ActiveSessions::handle(str_repeat('t', 40))])
            ->assertForbidden();
        $this->assertTrue(DB::table('sessions')->where('id', str_repeat('t', 40))->exists());
    }
}
