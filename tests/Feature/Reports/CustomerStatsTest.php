<?php

namespace Tests\Feature\Reports;

use App\Modules\Customers\Models\Customer;
use App\Modules\Orders\Enums\ServiceStatus;
use App\Modules\Orders\Models\Order;
use App\Modules\Payments\Models\Payment;
use App\Modules\Users\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * Slice 8A — statistik & daftar pelanggan (FR-ADM-CUS-02..07).
 */
class CustomerStatsTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->admin = User::factory()->admin()->create();
        $this->actingAs($this->admin);
    }

    private function order(Customer $customer, ServiceStatus $status, string $model = 'Galaxy A52'): Order
    {
        $order = Order::factory()->for($customer)->create(['device_model' => $model]);
        $order->forceFill(['service_status' => $status])->save();

        return $order;
    }

    public function test_stats_segments_and_list_columns(): void
    {
        $active = Customer::factory()->create(['name' => 'Aktif Satu']);
        $this->order($active, ServiceStatus::DalamPerbaikan, 'Redmi 9');

        $repeat = Customer::factory()->create(['name' => 'Repeat Dua']);
        $this->order($repeat, ServiceStatus::Selesai);
        $last = $this->order($repeat, ServiceStatus::Selesai, 'iPhone 11');
        Payment::query()->create([
            'order_id' => $last->id, 'type' => 'pembayaran', 'method' => 'tunai', 'amount' => 300000,
            'paid_at' => now(), 'recorded_by' => $this->admin->id, 'submission_token' => (string) Str::uuid(),
        ]);
        Payment::query()->create([
            'order_id' => $last->id, 'type' => 'refund', 'method' => 'tunai', 'amount' => 50000,
            'paid_at' => now(), 'recorded_by' => $this->admin->id, 'submission_token' => (string) Str::uuid(),
        ]);

        // Batal tidak dihitung sebagai repeat.
        $cancelled = Customer::factory()->create(['name' => 'Batal Tiga']);
        $this->order($cancelled, ServiceStatus::Selesai);
        $this->order($cancelled, ServiceStatus::Dibatalkan);

        Customer::factory()->create(['name' => 'Tanpa Pesanan']);

        $html = $this->get(route('admin.pelanggan'))->assertOk()->getContent();
        $this->assertStringContainsString('data-stat="total">4<', $html);
        $this->assertStringContainsString('data-stat="active">1<', $html);
        $this->assertStringContainsString('data-stat="repeat">1<', $html);
        $this->assertStringContainsString('data-stat="inactive">3<', $html);
        $this->assertStringContainsString('Samsung iPhone 11', $html);
        $this->assertStringContainsString('data-net-paid>Rp 250.000<', $html);

        $names = fn (string $segment) => $this->get(route('admin.pelanggan', ['segmen' => $segment]))->viewData('customers')->pluck('name')->sort()->values()->all();
        $this->assertSame(['Aktif Satu'], $names('aktif'));
        $this->assertSame(['Repeat Dua'], $names('repeat'));
        $this->assertSame(['Batal Tiga', 'Repeat Dua', 'Tanpa Pesanan'], $names('tidak_aktif'));
        $this->assertCount(4, $names('salah'));

        $this->get(route('admin.pelanggan.show', $repeat))->assertOk()
            ->assertSee('data-net-paid>Rp 250.000<', false)
            ->assertSee('Selesai');
    }
}
