<?php

namespace Tests\Feature\Owner;

use App\Modules\Orders\Models\Order;
use App\Modules\Users\Enums\Role;
use App\Modules\Users\Models\User;
use App\Support\Audit\AuditLog;
use App\Support\Branches\Branch;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

/**
 * Slice 10B — Owner mengelola akun toko & toko dari web (keputusan 1a 2a 3a 4a 5a).
 */
class StoreManagementTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    private Branch $serpong;

    protected function setUp(): void
    {
        parent::setUp();
        $this->serpong = Branch::factory()->inactive()->create(['code' => 'NS02', 'name' => 'Nayla Serpong']);
        $this->owner = User::factory()->owner()->create();
    }

    private function tempPasswordFrom(string $html): string
    {
        $this->assertSame(1, preg_match('/data-temp-password>([A-Za-z0-9]+)</', $html, $m));

        return $m[1];
    }

    public function test_owner_creates_store_account_with_one_time_password_that_must_be_changed(): void
    {
        $this->actingAs($this->owner);
        $this->get(route('owner.akun'))->assertOk()->assertSee('data-account-form', false);

        $response = $this->post(route('owner.akun.store'), [
            'name' => 'Admin Serpong', 'email' => 'Admin.Serpong@Nayla.test', 'role' => 'admin', 'branch' => 'NS02',
        ])->assertOk()->assertHeader('Cache-Control', 'no-store, private');
        $temp = $this->tempPasswordFrom($response->getContent());
        $this->assertSame(14, strlen($temp));
        $this->assertNull(session('status'));

        $account = User::query()->where('email', 'admin.serpong@nayla.test')->sole();
        $this->assertSame([Role::Admin, $this->serpong->id, true], [$account->role, $account->branch_id, $account->must_change_password]);
        $this->assertTrue(Hash::check($temp, $account->password));
        $this->assertStringNotContainsString($temp, json_encode(AuditLog::query()->get()->toArray()));
        $this->assertTrue(AuditLog::query()->where('action', 'account.created')->where('subject_id', $account->id)->exists());

        // Duplikat email & role Owner ditolak.
        $this->post(route('owner.akun.store'), ['name' => 'X', 'email' => 'admin.serpong@nayla.test', 'role' => 'teknisi', 'branch' => 'NS02'])->assertSessionHasErrors('email');
        $this->post(route('owner.akun.store'), ['name' => 'X', 'email' => 'x@nayla.test', 'role' => 'owner', 'branch' => 'NS02'])->assertSessionHasErrors('role');

        // Aktifkan toko dari web lalu login dengan password sementara → wajib ganti dulu.
        $this->serpong->forceFill(['address' => 'Jl. Raya Serpong'])->save();
        $this->patch(route('owner.cabang.status', $this->serpong), ['active' => 1])->assertSessionHasErrors('confirm');
        $this->patch(route('owner.cabang.status', $this->serpong), ['active' => 1, 'confirm' => 1])->assertSessionHasNoErrors();
        $this->assertTrue($this->serpong->fresh()->is_active);
        auth()->logout();

        $this->post(route('login.attempt'), ['email' => 'admin.serpong@nayla.test', 'password' => $temp]);
        $this->get(route('admin.dashboard'))->assertRedirect(route('password.change'));
        $this->get(route('password.change'))->assertOk()->assertSee('data-forced="1"', false);
        $this->put(route('password.change.update'), ['current_password' => $temp, 'password' => $temp, 'password_confirmation' => $temp])
            ->assertSessionHasErrors('password');
        $this->put(route('password.change.update'), ['current_password' => $temp, 'password' => 'SerpongBaru2026', 'password_confirmation' => 'SerpongBaru2026'])
            ->assertRedirect(route('admin.dashboard'));
        $this->get(route('admin.dashboard'))->assertOk();
        $this->assertFalse($account->fresh()->must_change_password);
    }

    public function test_reset_password_ends_old_sessions_and_last_admin_is_protected(): void
    {
        $admin = User::factory()->admin()->create(['email' => 'admin.itc@nayla.test']);
        $teknisi = User::factory()->teknisi()->create();

        // Sesi Admin ITC yang sedang terbuka.
        $this->actingAs($admin)->get(route('admin.dashboard'))->assertOk();

        $this->actingAs($this->owner);
        $temp = $this->tempPasswordFrom($this->post(route('owner.akun.reset', $admin))->assertOk()->getContent());
        $this->assertTrue(Hash::check($temp, $admin->fresh()->password));
        $this->assertTrue($admin->fresh()->must_change_password);
        $this->assertTrue(AuditLog::query()->where('action', 'account.password_reset')->exists());

        // Admin aktif terakhir di toko aktif tidak boleh dinonaktifkan; Teknisi boleh.
        $this->patch(route('owner.akun.status', $admin), ['active' => 0])->assertSessionHasErrors('account');
        $this->assertTrue($admin->fresh()->is_active);
        $this->patch(route('owner.akun.status', $teknisi), ['active' => 0])->assertSessionHasNoErrors();
        $this->assertFalse($teknisi->fresh()->is_active);

        // Akun Owner tidak dikelola dari web.
        $this->post(route('owner.akun.reset', $this->owner))->assertNotFound();
        $this->patch(route('owner.akun.status', $this->owner), ['active' => 0])->assertNotFound();

        // Staf tidak bisa membuka halaman kelola.
        $this->actingAs($teknisi->fresh()->forceFill(['is_active' => true]));
        $this->get(route('owner.akun'))->assertForbidden();
    }

    public function test_branch_page_shows_blockers_and_owner_changes_own_password(): void
    {
        $ns01 = Branch::query()->where('code', 'NS01')->sole();
        $admin = User::factory()->admin()->create();
        $this->actingAs($admin);
        Order::factory()->create(['order_number' => 'NS01-2612-0001']);

        $this->actingAs($this->owner);
        $this->get(route('owner.cabang'))->assertOk()
            ->assertSee('data-branch-card="NS02"', false)
            ->assertSee('Alamat toko belum diisi.')->assertSee('Belum ada akun Admin aktif untuk NS02.')
            ->assertSee('NS01 adalah cabang utama');

        $this->patch(route('owner.cabang.status', $this->serpong), ['active' => 1, 'confirm' => 1])->assertSessionHasErrors('branch_'.$this->serpong->id);
        $this->assertFalse($this->serpong->fresh()->is_active);
        $this->patch(route('owner.cabang.status', $ns01), ['active' => 0, 'confirm' => 1])->assertSessionHasErrors('branch_'.$ns01->id);

        $this->patch(route('owner.cabang.alamat', $this->serpong), ['address' => '  Jl.   Raya Serpong  '])->assertSessionHasNoErrors();
        $this->assertSame('Jl. Raya Serpong', $this->serpong->fresh()->address);
        $this->assertTrue(AuditLog::query()->where('action', 'branch.address_updated')->exists());

        // Owner ganti password sendiri.
        $this->get(route('password.change'))->assertOk()->assertSee('data-forced="0"', false);
        $this->put(route('password.change.update'), ['current_password' => 'salah', 'password' => 'PemilikBaru2026', 'password_confirmation' => 'PemilikBaru2026'])
            ->assertSessionHasErrors('current_password');
        $this->put(route('password.change.update'), ['current_password' => 'password', 'password' => 'PemilikBaru2026', 'password_confirmation' => 'PemilikBaru2026'])
            ->assertRedirect(route('owner.dashboard'));
        $this->get(route('owner.dashboard'))->assertOk();
        $this->assertTrue(Hash::check('PemilikBaru2026', $this->owner->fresh()->password));
    }
}
