<?php

namespace Tests\Feature\Owner;

use App\Modules\Orders\Enums\ServiceStatus;
use App\Modules\Orders\Models\Order;
use App\Modules\Users\Models\User;
use App\Support\Audit\AuditLog;
use App\Support\Audit\SecurityAudit;
use App\Support\Branches\Branch;
use App\Support\Branches\Exceptions\CrossBranchWriteRejected;
use App\Support\Branches\Exceptions\StaffBranchUnavailable;
use App\Support\Branches\OwnerBranchContext;
use Database\Factories\UserFactory;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PragmaRX\Google2FA\Google2FA;
use Tests\TestCase;

/**
 * Slice 10A — role Owner: lihat semua cabang (gabungan + per cabang), Audit Log semua cabang,
 * tanpa mengerjakan pesanan (keputusan 1a 2a 3a 5a).
 */
class OwnerAreaTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    private Branch $serpong;

    private User $itcAdmin;

    private User $serpongAdmin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->serpong = Branch::factory()->create(['code' => 'NS02', 'name' => 'Nayla Serpong']);
        Branch::factory()->inactive()->create(['code' => 'NS03', 'name' => 'Nayla Cisauk']);
        $this->owner = User::factory()->owner()->create(['name' => 'Ibu Pemilik']);
        $this->itcAdmin = User::factory()->admin()->create();
        $this->serpongAdmin = User::factory()->admin()->forBranch($this->serpong)->create();

        $this->actingAs($this->itcAdmin);
        Order::factory()->create(['order_number' => 'NS01-2612-0001']);
        Order::factory()->create(['order_number' => 'NS01-2612-0002']);
        app(SecurityAudit::class)->record('handover.recorded', 'order', Order::query()->first()->id, 1, $this->itcAdmin);
        $this->actingAs($this->serpongAdmin);
        $serpongOrder = Order::factory()->create(['order_number' => 'NS02-2612-0001']);
        app(SecurityAudit::class)->record('payment.recorded', 'order', $serpongOrder->id, $this->serpong->id, $this->serpongAdmin);
        auth()->logout();
    }

    public function test_owner_logs_in_to_overview_of_all_branches(): void
    {
        $this->actingAs($this->itcAdmin);
        $cancelled = Order::query()->where('order_number', 'NS01-2612-0002')->first();
        $cancelled->statusHistories()->create(['from_status' => ServiceStatus::BaruDicatat, 'to_status' => ServiceStatus::Dibatalkan, 'changed_by' => $this->itcAdmin->id]);
        auth()->logout();

        // Slice 11A: Owner lolos password -> wajib kode 2FA dulu.
        $this->post(route('login.attempt'), ['email' => $this->owner->email, 'password' => 'password'])
            ->assertRedirect(route('two-factor.challenge'));
        $this->post(route('two-factor.verify'), ['code' => (new Google2FA)->getCurrentOtp(UserFactory::TWO_FACTOR_TEST_SECRET)])
            ->assertRedirect(route('owner.dashboard'));

        $this->get(route('owner.dashboard', ['periode' => 'hari_ini']))->assertOk()
            ->assertSee('data-branch-row="NS01"', false)->assertSee('data-branch-row="NS02"', false)
            ->assertSee('data-branch-row="NS03"', false)->assertSee('NONAKTIF')
            ->assertSee('<strong data-flow="received">3</strong>', false)
            ->assertSeeInOrder(['data-flow="received"', 'data-flow="in_progress"', 'data-flow="ready"', 'data-flow="completed"', 'data-flow="cancelled"'], false)
            ->assertSee('<strong data-flow="cancelled">1</strong>', false)
            ->assertDontSee('route-admin', false);

        $csv = $this->get(route('owner.ekspor', ['periode' => 'hari_ini']))->assertOk()->streamedContent();
        $this->assertStringContainsString('NS02;"Nayla Serpong";1;', $csv);
        $this->assertStringContainsString('TOTAL;"Semua cabang";3;', $csv);
        $this->assertTrue(AuditLog::query()->where('action', 'report.exported')->where('user_id', $this->owner->id)->whereNull('branch_id')->exists());
    }

    public function test_owner_reads_audit_log_of_all_branches_with_branch_filter(): void
    {
        $this->actingAs($this->owner);

        $this->get(route('owner.audit'))->assertOk()
            ->assertSee('data-audit-action="handover.recorded"', false)->assertSee('data-audit-action="payment.recorded"', false)
            ->assertSee('NS01-2612-0001')->assertSee('NS02-2612-0001');

        $this->get(route('owner.audit', ['cabang' => 'NS02']))->assertOk()
            ->assertSee('data-audit-action="payment.recorded"', false)->assertDontSee('data-audit-action="handover.recorded"', false);
    }

    public function test_owner_cannot_work_orders_and_staff_cannot_open_owner_area(): void
    {
        $this->actingAs($this->owner);
        $this->get(route('admin.dashboard'))->assertForbidden();
        $this->get(route('admin.pesanan'))->assertForbidden();
        $this->get(route('teknisi.dashboard'))->assertForbidden();

        // Tanpa konteks cabang: baca data ber-cabang gagal tertutup.
        try {
            Order::query()->count();
            $this->fail('Owner tanpa konteks cabang tidak boleh membaca pesanan.');
        } catch (StaffBranchUnavailable) {
        }

        // Di dalam konteks Owner: baca boleh (cabang itu saja), tulis ditolak.
        $context = app(OwnerBranchContext::class);
        $this->assertSame(['NS02-2612-0001'], $context->run($this->serpong, fn () => Order::query()->pluck('order_number')->all()));
        $this->expectException(CrossBranchWriteRejected::class);
        $context->run($this->serpong, fn () => Order::factory()->create(['order_number' => 'NS02-2612-0009']));
    }

    public function test_staff_are_forbidden_from_owner_area_and_context(): void
    {
        foreach ([$this->itcAdmin, User::factory()->teknisi()->create()] as $staff) {
            $this->actingAs($staff);
            $this->get(route('owner.dashboard'))->assertForbidden();
            $this->get(route('owner.audit'))->assertForbidden();
        }

        $this->expectException(StaffBranchUnavailable::class);
        app(OwnerBranchContext::class)->run($this->serpong, fn () => null);
    }

    public function test_owner_account_is_provisioned_without_branch(): void
    {
        $this->artisan('nayla:staff-create', ['--role' => 'owner', '--name' => 'Pemilik', '--email' => 'pemilik@contoh.test', '--branch' => 'NS01'])
            ->expectsOutputToContain('tidak terikat cabang')->assertFailed();

        $this->artisan('nayla:staff-create', ['--role' => 'owner', '--name' => 'Pemilik', '--email' => 'pemilik@contoh.test'])
            ->expectsQuestion('Password (tidak ditampilkan)', 'UjiPemilikToko2026')
            ->expectsQuestion('Ulangi password', 'UjiPemilikToko2026')
            ->expectsOutputToContain('(semua cabang)')
            ->assertSuccessful();

        $this->assertNull(User::query()->where('email', 'pemilik@contoh.test')->sole()->branch_id);
    }
}
