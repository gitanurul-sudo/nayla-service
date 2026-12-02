<?php

namespace Tests\Feature\Orders;

use App\Modules\Orders\Enums\DeviceAccessMethod;
use App\Modules\Orders\Enums\Priority;
use App\Modules\Orders\Enums\ServiceStatus;
use App\Modules\Orders\Models\Order;
use App\Modules\Orders\Services\AssignmentService;
use App\Modules\Orders\Services\DeviceAccessVault;
use App\Modules\Users\Models\User;
use App\Support\Audit\AuditLog;
use App\Support\Branches\Branch;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/**
 * Penugasan, transisi status, prioritas (slice 3.2.6): AC-10–14, 38, 53; O8, PRIO-1a.
 */
class OrderWorkflowTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private User $technician;

    private Order $order;

    protected function setUp(): void
    {
        parent::setUp();

        $this->admin = User::factory()->admin()->create();
        $this->technician = User::factory()->teknisi()->create(['name' => 'Teknisi Satu']);
        $this->actingAs($this->admin);
        $this->order = Order::factory()->create();
    }

    private function assign(?User $technician = null): TestResponse
    {
        return $this->post(route('admin.pesanan.penugasan', $this->order), ['technician_id' => ($technician ?? $this->technician)->id]);
    }

    private function moveTo(string $status, ?string $note = null): TestResponse
    {
        return $this->post(route('admin.pesanan.status', $this->order), array_filter(['status' => $status, 'note' => $note]));
    }

    // ---- penugasan: AC-13, AC-14 ----------------------------------------------

    public function test_admin_assigns_and_reassigns_in_one_transaction(): void
    {
        $this->assign()->assertSessionHasNoErrors();
        $second = User::factory()->teknisi()->create(['name' => 'Teknisi Dua']);
        $this->assign($second)->assertSessionHasNoErrors();

        $assignments = $this->order->assignments()->orderBy('id')->get();
        $this->assertCount(2, $assignments);
        $this->assertSame(AssignmentService::END_REASSIGNED, $assignments[0]->end_reason);
        $this->assertSame($this->admin->id, $assignments[0]->ended_by);
        $this->assertNull($assignments[1]->ended_at);
        $this->assertSame($second->id, $this->order->activeAssignment->technician_id);

        $this->get(route('admin.pesanan.show', $this->order))->assertSee('Teknisi Dua')->assertSee('RIWAYAT PENUGASAN');
    }

    public function test_only_active_technician_of_same_branch_can_be_assigned(): void
    {
        $otherBranchTech = User::factory()->teknisi()->forBranch(Branch::factory()->create())->create();
        $inactiveTech = User::factory()->teknisi()->inactive()->create();
        $anotherAdmin = User::factory()->admin()->create();

        foreach ([$otherBranchTech, $inactiveTech, $anotherAdmin] as $user) {
            $this->assign($user)->assertSessionHasErrors('technician_id');
        }
        $this->post(route('admin.pesanan.penugasan', $this->order), ['technician_id' => 999999])->assertSessionHasErrors('technician_id');

        $this->assertSame(0, $this->order->assignments()->count());
    }

    public function test_assigning_same_technician_twice_is_rejected(): void
    {
        $this->assign();
        $this->assign()->assertSessionHasErrors('technician_id');
        $this->assertSame(1, $this->order->assignments()->count());
    }

    // ---- status: AC-10, AC-11, AC-12, O8, AC-53 --------------------------------

    public function test_inspection_requires_active_assignment(): void
    {
        $this->moveTo('dalam_pemeriksaan')->assertSessionHasErrors('status');
        $this->assertSame(ServiceStatus::BaruDicatat, $this->order->fresh()->service_status);

        $this->assign();
        $this->moveTo('dalam_pemeriksaan')->assertSessionHasNoErrors();

        $order = $this->order->fresh();
        $this->assertSame(ServiceStatus::DalamPemeriksaan, $order->service_status);
        $history = $order->statusHistories()->sole();
        $this->assertSame([ServiceStatus::BaruDicatat, ServiceStatus::DalamPemeriksaan, $this->admin->id],
            [$history->from_status, $history->to_status, $history->changed_by]);
    }

    public function test_transitions_of_later_slices_are_rejected(): void
    {
        foreach (['menunggu_persetujuan', 'dalam_perbaikan', 'siap_diambil', 'selesai', 'baru_dicatat'] as $status) {
            $this->moveTo($status)->assertSessionHasErrors('status');
        }
        $this->moveTo('ngawur')->assertSessionHasErrors('status');

        $this->assertSame(ServiceStatus::BaruDicatat, $this->order->fresh()->service_status);
        $this->assertSame(0, $this->order->statusHistories()->count());
    }

    public function test_cancel_requires_reason_and_records_it(): void
    {
        $this->moveTo('dibatalkan')->assertSessionHasErrors('note');
        $this->moveTo('dibatalkan', '   ')->assertSessionHasErrors('note');

        $this->moveTo('dibatalkan', 'Pelanggan batal, HP diambil')->assertSessionHasNoErrors();

        $history = $this->order->statusHistories()->sole();
        $this->assertSame(ServiceStatus::Dibatalkan, $history->to_status);
        $this->assertSame('Pelanggan batal, HP diambil', $history->note);
    }

    public function test_cancel_from_inspection_closes_assignment_and_clears_secret(): void
    {
        app(DeviceAccessVault::class)->record($this->order, DeviceAccessMethod::Pin, '482915', $this->admin->id);
        $this->assign();
        $this->moveTo('dalam_pemeriksaan');

        $this->moveTo('dibatalkan', 'Harga tidak disepakati')->assertSessionHasNoErrors();

        $order = $this->order->fresh();
        $this->assertSame(ServiceStatus::Dibatalkan, $order->service_status);
        // O8: penugasan aktif ditutup otomatis.
        $this->assertNull($order->activeAssignment);
        $this->assertSame(AssignmentService::END_ORDER_CANCELLED, $order->assignments()->sole()->end_reason);
        // AC-53: ciphertext NULL + cleared_at; lihat setelahnya 404.
        $access = $order->deviceAccess;
        $this->assertNull($access->secret);
        $this->assertNotNull($access->cleared_at);
        $this->post(route('admin.pesanan.akses', $order))->assertNotFound();
        // Audit "cleared" tanpa nilai.
        $log = AuditLog::query()->where('action', DeviceAccessVault::AUDIT_CLEARED)->sole();
        $this->assertSame($order->id, (int) $log->subject_id);
        $this->assertStringNotContainsString('482915', json_encode($log->getAttributes()));
    }

    public function test_cancelled_order_cannot_move_or_be_assigned(): void
    {
        $this->moveTo('dibatalkan', 'Batal');

        $this->moveTo('dalam_pemeriksaan')->assertSessionHasErrors('status');
        $this->moveTo('dibatalkan', 'Lagi')->assertSessionHasErrors('status');
        $this->assign()->assertSessionHasErrors('technician_id');
        $this->assertSame(1, $this->order->statusHistories()->count());
    }

    // ---- prioritas: AC-38, PRIO-1a --------------------------------------------

    public function test_priority_change_writes_history(): void
    {
        $this->post(route('admin.pesanan.prioritas', $this->order), ['priority' => 'tinggi'])->assertSessionHasNoErrors();

        $this->assertSame(Priority::Tinggi, $this->order->fresh()->priority);
        $change = $this->order->priorityChanges()->sole();
        $this->assertSame([Priority::Normal, Priority::Tinggi, $this->admin->id], [$change->from_priority, $change->to_priority, $change->changed_by]);
        $this->assertNotNull($change->created_at);

        $this->post(route('admin.pesanan.prioritas', $this->order), ['priority' => 'tinggi'])->assertSessionHasErrors('priority');
        $this->post(route('admin.pesanan.prioritas', $this->order), ['priority' => 'darurat'])->assertSessionHasErrors('priority');
        $this->assertSame(1, $this->order->priorityChanges()->count());
    }

    public function test_priority_cannot_change_on_terminal_order(): void
    {
        $this->moveTo('dibatalkan', 'Batal');

        $this->post(route('admin.pesanan.prioritas', $this->order), ['priority' => 'tinggi'])
            ->assertSessionHasErrors(['priority' => 'Prioritas tidak bisa diubah karena pesanan sudah dibatalkan.']);

        $this->assertSame(Priority::Normal, $this->order->fresh()->priority);
        $this->assertSame(0, $this->order->priorityChanges()->count());
    }

    public function test_priority_survives_reassignment(): void
    {
        $this->post(route('admin.pesanan.prioritas', $this->order), ['priority' => 'tinggi']);
        $this->assign();
        $this->assign(User::factory()->teknisi()->create());

        $this->assertSame(Priority::Tinggi, $this->order->fresh()->priority);
    }

    // ---- otorisasi ------------------------------------------------------------

    public function test_teknisi_cannot_change_status_assignment_or_priority(): void
    {
        $this->actingAs($this->technician);

        $this->assign()->assertForbidden();
        $this->moveTo('dibatalkan', 'x')->assertForbidden();
        $this->post(route('admin.pesanan.prioritas', $this->order), ['priority' => 'tinggi'])->assertForbidden();

        $this->assertSame(ServiceStatus::BaruDicatat, $this->order->fresh()->service_status);
    }

    public function test_admin_of_other_branch_gets_404(): void
    {
        $this->actingAs(User::factory()->admin()->forBranch(Branch::factory()->create())->create());

        $this->assign()->assertNotFound();
        $this->moveTo('dibatalkan', 'x')->assertNotFound();
        $this->post(route('admin.pesanan.prioritas', $this->order), ['priority' => 'tinggi'])->assertNotFound();
    }
}
