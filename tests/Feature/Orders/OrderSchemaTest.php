<?php

namespace Tests\Feature\Orders;

use App\Modules\Orders\Enums\Priority;
use App\Modules\Orders\Enums\ServiceStatus;
use App\Modules\Orders\Models\Order;
use App\Modules\Orders\Models\OrderAssignment;
use App\Modules\Orders\Models\OrderStatusHistory;
use App\Modules\Orders\Models\ServiceCategory;
use App\Modules\Users\Models\User;
use App\Support\Branches\Branch;
use App\Support\Branches\Exceptions\CrossBranchWriteRejected;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use LogicException;
use Tests\TestCase;

/**
 * Skema pesanan 3.2.3 (AC-19, AC-20 bagian 2, AC-37; D5, G12, §9.1).
 */
class OrderSchemaTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        $this->admin = User::factory()->admin()->create();
        $this->actingAs($this->admin);
    }

    public function test_new_order_defaults_to_normal_priority_and_baru_dicatat(): void
    {
        $order = Order::factory()->create()->refresh();

        $this->assertSame(Priority::Normal, $order->priority);
        $this->assertSame(ServiceStatus::BaruDicatat, $order->service_status);
        $this->assertSame((int) Branch::query()->where('code', 'NS01')->value('id'), $order->branch_id);
    }

    public function test_branch_id_from_input_is_ignored_or_rejected(): void
    {
        $other = Branch::factory()->create();

        // Isian massal: branch_id tidak fillable → diabaikan, cabang dari sesi staf.
        $order = Order::factory()->make();
        $order->fill(['branch_id' => $other->id]);
        $this->assertNull($order->branch_id);

        // Paksa cabang lain → ditolak.
        $this->expectException(CrossBranchWriteRejected::class);
        Order::factory()->create(['branch_id' => $other->id]);
    }

    public function test_staff_of_another_branch_cannot_see_the_order(): void
    {
        $order = Order::factory()->create();

        $this->actingAs(User::factory()->admin()->forBranch(Branch::factory()->create())->create());

        $this->assertNull(Order::find($order->id));
    }

    public function test_deactivated_category_is_still_shown_on_old_orders(): void
    {
        $category = ServiceCategory::factory()->create(['name' => 'Ganti Layar']);
        $order = Order::factory()->create(['service_category_id' => $category->id]);

        $category->deactivate();

        $this->assertSame('Ganti Layar', $order->fresh()->serviceCategory->name);
    }

    public function test_priority_lives_on_order_and_survives_reassignment(): void
    {
        $order = Order::factory()->create();
        $order->forceFill(['priority' => Priority::Tinggi])->save();
        $technician = User::factory()->teknisi()->create();

        $first = $order->assignments()->create([
            'technician_id' => $technician->id, 'assigned_by' => $this->admin->id, 'started_at' => Carbon::now(),
        ]);
        $first->forceFill(['ended_at' => Carbon::now(), 'ended_by' => $this->admin->id, 'end_reason' => 'diganti'])->save();
        $order->assignments()->create([
            'technician_id' => $technician->id, 'assigned_by' => $this->admin->id, 'started_at' => Carbon::now(),
        ]);

        $this->assertSame(Priority::Tinggi, $order->fresh()->priority);
        $this->assertSame(2, $order->assignments()->count());
        $this->assertNotNull($order->activeAssignment);
    }

    public function test_at_most_one_active_assignment_per_order(): void
    {
        $order = Order::factory()->create();
        $technician = User::factory()->teknisi()->create();
        $data = ['technician_id' => $technician->id, 'assigned_by' => $this->admin->id, 'started_at' => Carbon::now()];

        $order->assignments()->create($data);

        $this->expectException(UniqueConstraintViolationException::class);
        $order->assignments()->create($data);
    }

    public function test_generated_active_order_id_follows_ended_at(): void
    {
        $order = Order::factory()->create();
        $assignment = $order->assignments()->create([
            'technician_id' => User::factory()->teknisi()->create()->id,
            'assigned_by' => $this->admin->id,
            'started_at' => Carbon::now(),
        ]);

        $this->assertSame($order->id, (int) OrderAssignment::query()->whereKey($assignment->id)->value('active_order_id'));

        $assignment->forceFill(['ended_at' => Carbon::now()])->save();
        $this->assertNull(OrderAssignment::query()->whereKey($assignment->id)->value('active_order_id'));
    }

    public function test_status_history_is_append_only(): void
    {
        $order = Order::factory()->create();
        $history = $order->statusHistories()->create([
            'from_status' => null, 'to_status' => ServiceStatus::BaruDicatat, 'changed_by' => $this->admin->id,
        ]);

        $this->assertInstanceOf(OrderStatusHistory::class, $history);
        $this->assertNotNull($history->created_at);

        $this->expectException(LogicException::class);
        $history->update(['note' => 'ubah']);
    }

    public function test_status_history_cannot_be_deleted(): void
    {
        $order = Order::factory()->create();
        $history = $order->statusHistories()->create([
            'to_status' => ServiceStatus::BaruDicatat, 'changed_by' => $this->admin->id,
        ]);

        $this->expectException(LogicException::class);
        $history->delete();
    }

    public function test_order_cannot_move_to_another_branch(): void
    {
        $order = Order::factory()->create();

        $this->expectException(LogicException::class);
        $order->forceFill(['branch_id' => Branch::factory()->create()->id])->save();
    }
}
