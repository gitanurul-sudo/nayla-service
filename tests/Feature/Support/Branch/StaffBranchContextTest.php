<?php

namespace Tests\Feature\Support\Branch;

use App\Modules\Users\Models\User;
use App\Support\Branches\Branch;
use App\Support\Branches\Exceptions\StaffBranchUnavailable;
use App\Support\Branches\Middleware\EnsureStaffBranch;
use App\Support\Branches\StaffBranchContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Route;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * Konteks cabang staf + middleware staff.branch (ADR-001 §7.3 A).
 */
class StaffBranchContextTest extends TestCase
{
    use RefreshDatabase;

    /** Middleware tambahan yang boleh dipasang setelah staff.branch (follow-up 2 Des 2026). */
    private const ALLOWED_EXTRA_MIDDLEWARE = ['throttle:device-access', 'throttle:stock-import'];

    private function ns01(): Branch
    {
        return Branch::query()->where('code', 'NS01')->firstOrFail();
    }

    /**
     * @return array<string, array{string, string}>
     */
    public static function staffAreas(): array
    {
        return [
            'admin' => ['admin', '/admin/dashboard'],
            'teknisi' => ['teknisi', '/teknisi/dashboard'],
        ];
    }

    #[DataProvider('staffAreas')]
    public function test_staff_with_valid_active_branch_is_allowed(string $role, string $uri): void
    {
        $user = User::factory()->{$role}()->create();

        $this->assertSame($this->ns01()->id, $user->branch_id);
        $this->actingAs($user)->get($uri)->assertOk();
    }

    #[DataProvider('staffAreas')]
    public function test_staff_without_branch_is_rejected_without_fallback(string $role, string $uri): void
    {
        // Hanya ada satu cabang aktif — tetap TIDAK boleh dipakai sebagai fallback.
        $this->assertSame(1, Branch::query()->active()->count());
        $user = User::factory()->{$role}()->withoutBranch()->create();

        $this->assertRejected($user, $uri, StaffBranchUnavailable::MISSING_BRANCH);
    }

    #[DataProvider('staffAreas')]
    public function test_staff_on_inactive_branch_is_rejected(string $role, string $uri): void
    {
        $branch = Branch::factory()->inactive()->create();
        $user = User::factory()->{$role}()->forBranch($branch)->create();

        $this->assertRejected($user, $uri, StaffBranchUnavailable::BRANCH_INACTIVE);
    }

    #[DataProvider('staffAreas')]
    public function test_staff_on_unknown_branch_is_rejected(string $role, string $uri): void
    {
        // Foreign key mencegah branch_id fiktif tersimpan; akun di-make() untuk
        // mensimulasikan referensi cabang yang tidak ditemukan. remember_token
        // dikosongkan agar logout tidak mencoba menyimpan akun fiktif ini.
        $user = User::factory()->{$role}()->forBranch(999999)->make(['id' => 424242, 'remember_token' => null]);

        $this->assertRejected($user, $uri, StaffBranchUnavailable::BRANCH_NOT_FOUND);
    }

    public function test_branch_deactivated_during_session_ends_the_session(): void
    {
        $admin = User::factory()->admin()->create();
        $this->actingAs($admin)->get('/admin/dashboard')->assertOk();

        $this->ns01()->forceFill(['is_active' => false])->save();

        $this->get('/admin/dashboard')
            ->assertRedirect(route('login'))
            ->assertSessionHasErrors(['email' => EnsureStaffBranch::MESSAGE]);
        $this->assertGuest();
    }

    public function test_login_without_branch_ends_at_login_page_with_generic_message(): void
    {
        $teknisi = User::factory()->teknisi()->withoutBranch()->create();

        $this->followingRedirects()
            ->post('/login', ['email' => $teknisi->email, 'password' => 'password'])
            ->assertOk()
            ->assertViewIs('auth.login')
            ->assertSee(EnsureStaffBranch::MESSAGE);

        $this->assertGuest();
    }

    public function test_rejection_message_does_not_reveal_internal_details(): void
    {
        foreach (['cabang', 'branch', 'NS01', 'nonaktif'] as $word) {
            $this->assertStringNotContainsStringIgnoringCase($word, EnsureStaffBranch::MESSAGE);
        }
    }

    public function test_inactive_account_check_still_runs_first(): void
    {
        $admin = User::factory()->admin()->inactive()->withoutBranch()->create();

        $this->actingAs($admin)->get('/admin/dashboard')
            ->assertRedirect(route('login'))
            ->assertSessionHasErrors(['email' => 'Akun Anda tidak aktif. Hubungi Admin.']);
    }

    public function test_role_check_runs_before_branch_check(): void
    {
        $teknisi = User::factory()->teknisi()->withoutBranch()->create();

        $this->actingAs($teknisi)->get('/admin/dashboard')->assertForbidden();
    }

    public function test_every_staff_route_runs_branch_middleware_after_auth_and_role(): void
    {
        $checked = 0;

        foreach (Route::getRoutes() as $route) {
            $name = (string) $route->getName();
            $area = str_starts_with($name, 'admin.') ? 'admin' : (str_starts_with($name, 'teknisi.') ? 'teknisi' : null);

            if ($area === null) {
                continue;
            }

            $middleware = $route->gatherMiddleware();

            // Lima middleware wajib selalu di depan, urutannya tetap.
            $this->assertSame(
                ['web', 'auth', 'auth.session', "role:{$area}", 'staff.branch'],
                array_slice($middleware, 0, 5),
                "Urutan middleware route {$name} tidak sesuai ADR-001 §7.3 A."
            );
            // Tambahan hanya boleh SETELAH staff.branch dan dari daftar yang disetujui.
            $this->assertSame(
                [],
                array_values(array_diff(array_slice($middleware, 5), self::ALLOWED_EXTRA_MIDDLEWARE)),
                "Route {$name} memakai middleware tambahan yang belum disetujui."
            );
            $checked++;
        }

        // 10 halaman staf + 5 route Manajemen Pelanggan (Fase 3.1)
        // + 7 route Kategori Layanan (Fase 3.2.2)
        // + 4 route penerimaan pesanan & riwayat pelanggan (Fase 3.2.4)
        // + 5 route koreksi, foto, dan lihat akses (Fase 3.2.5)
        // + 3 route penugasan, status, prioritas (Fase 3.2.6)
        // + 3 route detail, foto, lihat akses Teknisi (Fase 3.2.7)
        // + 2 route foto & hubungi konsultasi (Slice 2)
        // + 12 route sparepart, stok, data master (Inventori Dasar)
        // + 15 route diagnosis (Slice 3A) + 2 route penawaran (Slice 3B)
        // + 1 route audit log (follow-up; update-status kini redirect, tetap dihitung)
        // + 1 route publikasi update pelanggan (Slice 4)
        // + 5 route import stok dari file (Slice 13B)
        // + 2 route Tutup Toko (Slice 12C)
        // + 2 route keputusan langsung pelanggan Ditunggu (admin & teknisi).
        // + 1 route ganti cepat mode layanan (admin).
        // + 1 route ubah harga cepat dari baris katalog (CR-UJI-9).
        // + 1 route kualitas baru dari form Stok Masuk (CR-UJI-12).
        // + 5 route update harga dari Excel supplier (CR-UJI-31).
        // + 1 route stok minimum dari halaman detail sparepart.
        // + 1 route stok minimum massal per kategori.
        $this->assertSame(124, $checked, 'Seluruh 124 route staf harus diperiksa.');
    }

    public function test_branch_from_request_input_is_never_used(): void
    {
        $other = Branch::factory()->create();
        $admin = User::factory()->admin()->forBranch($other)->create();

        Route::middleware(['web', 'auth', 'auth.session', 'role:admin', 'staff.branch'])
            ->match(['GET', 'POST'], '/_uji/konteks-staf', fn (StaffBranchContext $context) => ['branch_id' => $context->id()]);

        $ns01 = $this->ns01()->id;

        $this->actingAs($admin)
            ->withHeader('X-Branch-Id', (string) $ns01)
            ->withCookie('branch_id', (string) $ns01)
            ->get("/_uji/konteks-staf?branch_id={$ns01}&branch=NS01")
            ->assertOk()
            ->assertExactJson(['branch_id' => $other->id]);

        $this->actingAs($admin)
            ->post('/_uji/konteks-staf', ['branch_id' => $ns01, 'branch' => 'NS01'])
            ->assertOk()
            ->assertExactJson(['branch_id' => $other->id]);
    }

    public function test_context_fails_closed_without_authenticated_user(): void
    {
        try {
            app(StaffBranchContext::class)->branch();
            $this->fail('Konteks staf tanpa login seharusnya gagal.');
        } catch (StaffBranchUnavailable $e) {
            $this->assertSame(StaffBranchUnavailable::NOT_AUTHENTICATED, $e->reason);
            $this->assertSame(403, $e->getStatusCode());
        }
    }

    public function test_context_returns_the_branch_of_the_authenticated_account_only(): void
    {
        $other = Branch::factory()->create();

        $this->actingAs(User::factory()->teknisi()->forBranch($other)->create());

        $this->assertSame($other->id, app(StaffBranchContext::class)->id());
    }

    private function assertRejected(User $user, string $uri, string $reason): void
    {
        Log::spy();

        $this->actingAs($user)->get($uri)
            ->assertRedirect(route('login'))
            ->assertSessionHasErrors(['email' => EnsureStaffBranch::MESSAGE]);

        $this->assertGuest();

        Log::shouldHaveReceived('warning')->withArgs(function (string $message, array $context) use ($user, $reason) {
            return $context['reason'] === $reason
                && $context['user_id'] === $user->getAuthIdentifier()
                && ! str_contains(json_encode($context), (string) $user->email);
        })->once();
    }
}
