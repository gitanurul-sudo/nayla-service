<?php

namespace Tests\Feature\Orders;

use App\Modules\Orders\Enums\DeviceAccessMethod;
use App\Modules\Orders\Enums\Priority;
use App\Modules\Orders\Enums\ServiceMode;
use App\Modules\Orders\Enums\ServiceStatus;
use App\Modules\Orders\Models\Order;
use App\Modules\Orders\Services\AssignmentService;
use App\Modules\Orders\Services\DeviceAccessVault;
use App\Modules\Orders\Services\OrderPhotoStorage;
use App\Modules\Orders\Services\StatusTransitionService;
use App\Modules\Users\Models\User;
use App\Support\Audit\AuditLog;
use App\Support\Branches\Branch;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/**
 * Sisi akun Teknisi (slice 3.2.7): AC-15, 16, 17, 50, 51, 55; D5, D8, G1, G1b, AR-4.
 */
class TechnicianOrderAccessTest extends TestCase
{
    use RefreshDatabase;

    private const SECRET = '739184';

    private User $admin;

    private User $technician;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake(OrderPhotoStorage::DISK);
        $this->admin = User::factory()->admin()->create();
        $this->technician = User::factory()->teknisi()->create(['name' => 'Akun Teknisi NS01']);
        $this->actingAs($this->admin);
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    private function order(array $attributes = [], ?User $assignTo = null): Order
    {
        $order = Order::factory()->create($attributes);
        $path = "orders/{$order->id}/awal.jpg";
        Storage::disk(OrderPhotoStorage::DISK)->put($path, 'jpeg-bytes');
        $order->photos()->create([
            'stage' => 'penerimaan', 'is_initial' => true, 'disk' => OrderPhotoStorage::DISK,
            'path' => $path, 'mime' => 'image/jpeg', 'size_bytes' => 10, 'uploaded_by' => $this->admin->id,
        ]);
        app(DeviceAccessVault::class)->record($order, DeviceAccessMethod::Pin, self::SECRET, $this->admin->id);

        if ($assignTo) {
            app(AssignmentService::class)->assign($order, $assignTo, $this->admin);
        }

        return $order->fresh();
    }

    private function asTechnician(?User $user = null): static
    {
        return $this->actingAs($user ?? $this->technician);
    }

    // ---- AC-15: antrean ---------------------------------------------------------

    public function test_queue_shows_active_assignments_high_priority_first_then_oldest(): void
    {
        $oldNormal = $this->order(['created_at' => Carbon::parse('2026-11-01 08:00')], $this->technician);
        $newHigh = $this->order(['priority' => Priority::Tinggi, 'created_at' => Carbon::parse('2026-11-20 08:00')], $this->technician);
        $oldHigh = $this->order(['priority' => Priority::Tinggi, 'created_at' => Carbon::parse('2026-11-05 08:00')], $this->technician);
        $unassigned = $this->order();
        $otherTech = $this->order([], User::factory()->teknisi()->create());

        $this->asTechnician()->get(route('teknisi.antrean'))
            ->assertOk()
            ->assertSeeInOrder([$oldHigh->order_number, $newHigh->order_number, $oldNormal->order_number])
            ->assertDontSee($unassigned->order_number)
            ->assertDontSee($otherTech->order_number)
            // Daftar antrean tidak memuat data pelanggan.
            ->assertDontSee($oldHigh->customer->name);
    }

    public function test_queue_puts_workable_first_shows_next_step_stage_tabs_and_theme_toggle(): void
    {
        // CR-UJI-17: menunggu persetujuan di bawah; pelanggan ditunggu didahulukan; langkah berikutnya per status.
        $approval = $this->order(['service_status' => ServiceStatus::MenungguPersetujuan, 'created_at' => Carbon::parse('2026-11-01 08:00')], $this->technician);
        $old = $this->order(['created_at' => Carbon::parse('2026-11-02 08:00')], $this->technician);
        $waiting = $this->order(['service_mode' => ServiceMode::Ditunggu, 'created_at' => Carbon::parse('2026-11-10 08:00')], $this->technician);

        $this->asTechnician()->get(route('teknisi.antrean'))->assertOk()
            ->assertSeeInOrder([$waiting->order_number, $old->order_number, $approval->order_number])
            ->assertSee('data-waiting', false)
            ->assertSee('jangan dikerjakan dulu')
            ->assertSee('data-theme-toggle', false)
            ->assertSee('class="nav-badge"', false);

        $this->get(route('teknisi.antrean', ['tahap' => 'tunggu']))
            ->assertSee('data-row-link="'.route('teknisi.pesanan.show', $approval).'"', false)
            ->assertDontSee('data-row-link="'.route('teknisi.pesanan.show', $old).'"', false);
    }

    public function test_ready_for_pickup_tab_lists_orders_finished_by_this_account(): void
    {
        // CR-UJI-20: selesai dikerjakan akun ini, menunggu pelanggan.
        $done = $this->order(['service_status' => ServiceStatus::SiapDiambil], $this->technician);
        app(AssignmentService::class)->endActive($done, $this->admin, AssignmentService::END_REPAIR_DONE);
        $active = $this->order([], $this->technician);

        $this->asTechnician()->get(route('teknisi.antrean'))->assertOk()
            ->assertSee('data-stage="siap"', false)
            ->assertDontSee('data-row-link="'.route('teknisi.pesanan.show', $done).'"', false);
        $this->get(route('teknisi.antrean', ['tahap' => 'siap']))
            ->assertSee('data-row-link="'.route('teknisi.pesanan.show', $done).'"', false)
            ->assertDontSee('data-row-link="'.route('teknisi.pesanan.show', $active).'"', false)
            ->assertSee('menunggu pelanggan ambil');

        // CR-UJI-24: kartu dashboard menghitung HP yang sama dan menuju tab Siap diambil.
        $this->get(route('teknisi.dashboard'))->assertOk()
            ->assertSee('data-count="ready">1<', false)
            ->assertSee(route('teknisi.antrean', ['tahap' => 'siap']), false);
    }

    public function test_technician_pages_filter_by_date(): void
    {
        // CR-UJI-18: Hari Ini / Kemarin / rentang di antrean, diagnosis, riwayat, dashboard.
        Carbon::setTestNow(Carbon::parse('2026-12-11 05:00', 'UTC')); // 12:00 WIB
        $today = $this->order(['created_at' => Carbon::parse('2026-12-11 02:00', 'UTC')], $this->technician);
        $old = $this->order(['created_at' => Carbon::parse('2026-12-01 02:00', 'UTC')], $this->technician);

        $this->asTechnician()->get(route('teknisi.antrean', ['periode' => 'hari_ini']))->assertOk()
            ->assertSee('data-date-filter', false)
            ->assertSee($today->order_number)->assertDontSee($old->order_number);
        $this->get(route('teknisi.antrean', ['periode' => 'rentang', 'dari' => '2026-12-01', 'sampai' => '2026-12-02']))
            ->assertSee($old->order_number)->assertDontSee($today->order_number);
        $this->get(route('teknisi.antrean'))->assertSee($today->order_number)->assertSee($old->order_number);
        $this->get(route('teknisi.diagnosis', ['periode' => 'kemarin']))->assertOk()->assertDontSee($today->order_number);
        $this->get(route('teknisi.riwayat', ['periode' => 'hari_ini']))->assertOk()->assertSee('data-date-filter', false);
        $this->get(route('teknisi.dashboard'))->assertOk()->assertSee('SELESAI · 7 HARI TERAKHIR');
        $this->get(route('teknisi.dashboard', ['periode' => 'semua']))->assertOk()->assertSee('SELESAI · 7 HARI TERAKHIR');
        $this->get(route('teknisi.dashboard', ['periode' => 'hari_ini']))->assertSee('SELESAI · HARI INI');
        Carbon::setTestNow();
    }

    public function test_dashboard_cards_are_counted_from_database(): void
    {
        $this->order(['priority' => Priority::Tinggi], $this->technician);
        $this->order([], $this->technician);
        $reassigned = $this->order([], $this->technician);
        app(AssignmentService::class)->assign($reassigned, User::factory()->teknisi()->create(), $this->admin);

        $html = $this->asTechnician()->get(route('teknisi.dashboard'))->assertOk()->getContent();

        $this->assertStringContainsString('data-count="active">2<', $html);
        $this->assertStringContainsString('data-count="high">1<', $html);
        // Slice 5B (FR-TEK-DSH-03): kartu ketiga = perbaikan teknis selesai minggu ini, bukan
        // penugasan yang berakhir (dialihkan tidak dihitung). Diuji lengkap di RepairFlowTest.
        $this->assertStringContainsString('data-count="finished">0<', $html);
    }

    // ---- AC-16, AC-51: isolasi --------------------------------------------------

    public function test_order_without_assignment_or_from_other_branch_is_404(): void
    {
        $unassigned = $this->order();
        $mine = $this->order([], $this->technician);
        $photo = $unassigned->photos()->first();

        $this->asTechnician();
        $this->get(route('teknisi.pesanan.show', $unassigned))->assertNotFound();
        $this->get(route('teknisi.pesanan.foto', [$unassigned, $photo]))->assertNotFound();
        $this->post(route('teknisi.pesanan.akses', $unassigned))->assertNotFound();
        // Foto pesanan lain lewat pesanan milik sendiri tetap 404.
        $this->get(route('teknisi.pesanan.foto', [$mine, $photo]))->assertNotFound();

        $this->asTechnician(User::factory()->teknisi()->create());
        $this->get(route('teknisi.pesanan.show', $mine))->assertNotFound();
        $this->post(route('teknisi.pesanan.akses', $mine))->assertNotFound();

        $this->asTechnician(User::factory()->teknisi()->forBranch(Branch::factory()->create())->create());
        $this->get(route('teknisi.pesanan.show', $mine))->assertNotFound();
        $this->post(route('teknisi.pesanan.akses', $mine))->assertNotFound();

        $this->assertSame(0, AuditLog::query()->count());
    }

    public function test_admin_and_guest_cannot_use_technician_routes(): void
    {
        $order = $this->order([], $this->technician);

        $this->get(route('teknisi.pesanan.show', $order))->assertForbidden();
        $this->post(route('teknisi.pesanan.akses', $order))->assertForbidden();

        $this->asTechnician()->post(route('admin.pesanan.akses', $order))->assertForbidden();

        auth()->logout();
        $this->get(route('teknisi.pesanan.show', $order))->assertRedirect(route('login'));
        $this->post(route('teknisi.pesanan.akses', $order))->assertRedirect(route('login'));
    }

    // ---- penugasan aktif: detail + foto + nilai (G1, AC-50, AC-51) -------------

    public function test_active_assignment_sees_detail_photos_and_can_reveal_with_audit(): void
    {
        $order = $this->order([], $this->technician);
        $photo = $order->photos()->first();

        $this->asTechnician()->get(route('teknisi.pesanan.show', $order))
            ->assertOk()
            ->assertSee($order->complaint)
            ->assertSee($order->customer->name)
            ->assertSee(route('teknisi.pesanan.foto', [$order, $photo]), false)
            ->assertSee('id="revealAccess"', false)
            ->assertDontSee(self::SECRET);

        $this->get(route('teknisi.pesanan.foto', [$order, $photo]))
            ->assertOk()
            ->assertHeader('Cache-Control', 'no-store, private');

        $response = $this->post(route('teknisi.pesanan.akses', $order))
            ->assertOk()
            ->assertJson(['value' => self::SECRET]);
        $this->assertStringContainsString('no-store', $response->headers->get('Cache-Control'));

        $log = AuditLog::query()->where('action', DeviceAccessVault::AUDIT_VIEWED)->sole();
        $this->assertSame($this->technician->id, (int) $log->user_id);
        $this->assertStringNotContainsString(self::SECRET, json_encode($log->getAttributes()));
    }

    // ---- penugasan berakhir: G1b, AC-17 -----------------------------------------

    public function test_after_reassignment_detail_stays_read_only_without_photos_customer_or_secret(): void
    {
        $order = $this->order([], $this->technician);
        app(AssignmentService::class)->assign($order, User::factory()->teknisi()->create(), $this->admin);
        $photo = $order->photos()->first();

        $this->asTechnician()->get(route('teknisi.pesanan.show', $order))
            ->assertOk()
            ->assertSee($order->device_brand)
            ->assertSee($order->complaint)
            ->assertSee('diganti')
            ->assertDontSee($order->customer->name)
            ->assertDontSee($order->customer->displayPhone())
            ->assertDontSee(route('teknisi.pesanan.foto', [$order, $photo]), false)
            ->assertDontSee('revealAccess')
            ->assertDontSee(self::SECRET);

        $this->get(route('teknisi.pesanan.foto', [$order, $photo]))->assertNotFound();
        $this->post(route('teknisi.pesanan.akses', $order))->assertNotFound();
        $this->assertSame(0, AuditLog::query()->where('action', DeviceAccessVault::AUDIT_VIEWED)->count());

        $this->get(route('teknisi.antrean'))->assertDontSee($order->order_number);
    }

    public function test_history_lists_ended_assignments_with_minimum_information(): void
    {
        $reassigned = $this->order([], $this->technician);
        app(AssignmentService::class)->assign($reassigned, User::factory()->teknisi()->create(), $this->admin);

        $cancelled = $this->order([], $this->technician);
        app(StatusTransitionService::class)->transition($cancelled, ServiceStatus::Dibatalkan, $this->admin, 'Pelanggan batal');

        $active = $this->order([], $this->technician);

        $this->asTechnician()->get(route('teknisi.riwayat'))
            ->assertOk()
            ->assertSee($reassigned->order_number)
            ->assertSee($cancelled->order_number)
            ->assertSee('pesanan dibatalkan')
            ->assertSee('Dibatalkan')
            ->assertDontSee($active->order_number)
            ->assertDontSee($reassigned->customer->name)
            ->assertDontSee($cancelled->customer->name);

        $this->get(route('teknisi.pesanan.show', $cancelled))->assertOk()->assertDontSee('revealAccess');
        $this->post(route('teknisi.pesanan.akses', $cancelled))->assertNotFound();
    }

    public function test_reassigned_back_to_same_account_regains_full_access(): void
    {
        $order = $this->order([], $this->technician);
        app(AssignmentService::class)->assign($order, User::factory()->teknisi()->create(), $this->admin);
        app(AssignmentService::class)->assign($order->fresh(), $this->technician, $this->admin);

        $this->asTechnician()->get(route('teknisi.pesanan.show', $order))->assertOk()->assertSee($order->customer->name);
        $this->post(route('teknisi.pesanan.akses', $order))->assertOk();
    }

    // ---- AC-55: akun bersama -----------------------------------------------------

    public function test_shared_account_pages_do_not_claim_individual_identity(): void
    {
        $order = $this->order([], $this->technician);

        // Orang lain memakai akun yang sama (mis. nama akun diganti) — penugasan tidak berubah.
        $this->technician->forceFill(['name' => 'Teknisi Shift Sore'])->save();

        foreach (['teknisi.dashboard', 'teknisi.antrean', 'teknisi.riwayat'] as $route) {
            $this->asTechnician($this->technician->fresh())->get(route($route))
                ->assertOk()
                ->assertDontSee('Antrean Saya')
                ->assertDontSee('Riwayat Anda')
                ->assertDontSee('Selamat pagi');
        }

        $this->get(route('teknisi.antrean'))->assertSee($order->order_number);
        $this->assertSame($this->technician->id, $order->activeAssignment->technician_id);
    }
}
