<?php

namespace Tests\Feature\Users;

use App\Modules\Users\Models\User;
use App\Support\Branches\Branch;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\PendingCommand;
use Tests\TestCase;

/**
 * Cabang pada provisioning akun staf `nayla:staff-create` (ADR-001 §7.3 C).
 * Skenario P1–P7: docs/implementation/PHASE-2-ROADMAP.md §3, slice 2.1.
 * Semua akun hanya dibuat di nayla_service_test.
 *
 * Kasus gagal tidak menjawab pertanyaan password: bila command tetap meminta
 * password, test gagal — membuktikan cabang ditentukan sebelum apa pun dibuat.
 */
class StaffProvisioningBranchTest extends TestCase
{
    use RefreshDatabase;

    private const PASSWORD = 'UjiCabangStaf2026';

    private function ns01(): Branch
    {
        return Branch::query()->where('code', 'NS01')->firstOrFail();
    }

    /**
     * @param  array<string, string>  $options
     */
    private function provision(string $email, array $options = [], string $role = 'admin'): PendingCommand
    {
        return $this->artisan('nayla:staff-create', ['--role' => $role, '--name' => 'Staf Uji', '--email' => $email] + $options)
            ->expectsQuestion('Password (tidak ditampilkan)', self::PASSWORD)
            ->expectsQuestion('Ulangi password', self::PASSWORD)
            ->doesntExpectOutputToContain(self::PASSWORD);
    }

    /**
     * @param  array<string, string>  $options
     */
    private function provisionFails(array $options, string $message): void
    {
        $this->artisan('nayla:staff-create', ['--role' => 'admin', '--name' => 'Staf Uji', '--email' => 'gagal@contoh.test'] + $options)
            ->expectsOutputToContain($message)
            ->assertFailed();

        $this->assertDatabaseCount('users', 0);
    }

    /** P1 */
    public function test_p1_explicit_active_branch_code(): void
    {
        $this->provision('admin@contoh.test', ['--branch' => 'NS01'])
            ->expectsOutputToContain('(cabang NS01)')
            ->assertSuccessful();

        $this->assertSame($this->ns01()->id, User::sole()->branch_id);
    }

    /** P2 */
    public function test_p2_unknown_branch_code_fails(): void
    {
        $this->provisionFails(['--branch' => 'NS99'], 'Cabang dengan kode "NS99" tidak ditemukan');
    }

    /** P2 (tambahan): kode harus persis — "ns01" tidak dianggap NS01. */
    public function test_p2_branch_code_must_match_exactly(): void
    {
        $this->provisionFails(['--branch' => 'ns01'], 'Cabang dengan kode "ns01" tidak ditemukan');
    }

    /** P3 (Slice 9B): akun boleh disiapkan untuk cabang nonaktif, tapi belum bisa masuk sampai cabang aktif. */
    public function test_p3_inactive_branch_code_prepares_account_that_cannot_log_in(): void
    {
        $branch = Branch::factory()->inactive()->create(['code' => 'NS02']);

        $this->provision('serpong@contoh.test', ['--branch' => 'NS02'])->expectsOutputToContain('(cabang NS02)')->assertSuccessful();
        $user = User::sole();
        $this->assertSame($branch->id, $user->branch_id);

        $this->actingAs($user)->get(route('admin.dashboard'))->assertRedirect();
        $this->assertGuest();
    }

    /** P4 */
    public function test_p4_without_option_uses_the_only_active_branch(): void
    {
        $this->provision('teknisi@contoh.test', role: 'teknisi')->assertSuccessful();

        $this->assertSame($this->ns01()->id, User::sole()->branch_id);
    }

    /** P4 (tambahan): satu-satunya cabang aktif tidak harus NS01. */
    public function test_p4_only_active_branch_need_not_be_ns01(): void
    {
        $this->ns01()->forceFill(['is_active' => false])->save();
        $other = Branch::factory()->create(['code' => 'NS02']);

        $this->provision('teknisi@contoh.test', role: 'teknisi')
            ->expectsOutputToContain('(cabang NS02)')
            ->assertSuccessful();

        $this->assertSame($other->id, User::sole()->branch_id);
    }

    /** P5 */
    public function test_p5_without_option_and_no_active_branch_fails(): void
    {
        $this->ns01()->forceFill(['is_active' => false])->save();

        $this->provisionFails([], 'jumlah cabang aktif 0 (harus tepat 1)');
    }

    /** P6 */
    public function test_p6_without_option_and_two_active_branches_fails(): void
    {
        Branch::factory()->create(['code' => 'NS02']);

        $this->provisionFails([], 'jumlah cabang aktif lebih dari 1 (harus tepat 1)');
    }

    /** P6 (tambahan): dengan dua cabang aktif, kode eksplisit tetap berhasil. */
    public function test_p6_explicit_code_works_with_two_active_branches(): void
    {
        $other = Branch::factory()->create(['code' => 'NS02']);

        $this->provision('admin2@contoh.test', ['--branch' => 'NS02'])->assertSuccessful();

        $this->assertSame($other->id, User::sole()->branch_id);
    }

    /** P7 */
    public function test_p7_successful_accounts_always_have_a_branch_and_are_not_limited(): void
    {
        $this->provision('admin1@contoh.test')->assertSuccessful();
        $this->provision('admin2@contoh.test', ['--branch' => 'NS01'])->assertSuccessful();
        $this->provision('teknisi1@contoh.test', role: 'teknisi')->assertSuccessful();
        $this->provision('teknisi2@contoh.test', role: 'teknisi')->assertSuccessful();

        $this->assertSame(4, User::count(), 'Jumlah akun tidak dibatasi.');
        $this->assertSame(0, User::whereNull('branch_id')->count(), 'branch_id tidak pernah NULL.');
        $this->assertSame(4, User::where('branch_id', $this->ns01()->id)->count());
    }

    /** Rotasi password tetap berfungsi dan tidak mengubah cabang. */
    public function test_password_rotation_keeps_branch(): void
    {
        $this->provision('teknisi@contoh.test', role: 'teknisi')->assertSuccessful();
        $branchId = User::sole()->branch_id;

        $this->artisan('nayla:staff-password', ['email' => 'teknisi@contoh.test'])
            ->expectsQuestion('Password baru (tidak ditampilkan)', 'RotasiCabang2026')
            ->expectsQuestion('Ulangi password baru', 'RotasiCabang2026')
            ->doesntExpectOutputToContain('RotasiCabang2026')
            ->assertSuccessful();

        $this->assertSame($branchId, User::sole()->branch_id);
    }

    public function test_provisioned_account_passes_the_staff_branch_middleware(): void
    {
        $this->provision('teknisi@contoh.test', role: 'teknisi')->assertSuccessful();

        $this->post('/login', ['email' => 'teknisi@contoh.test', 'password' => self::PASSWORD])
            ->assertRedirect(route('teknisi.dashboard'));
        $this->get('/teknisi/dashboard')->assertOk();
    }
}
