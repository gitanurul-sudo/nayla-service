<?php

namespace Tests\Feature\Orders;

use App\Modules\Orders\Enums\Priority;
use App\Modules\Orders\Enums\ServiceMode;
use App\Modules\Orders\Enums\ServiceStatus;
use App\Modules\Orders\Models\Order;
use App\Modules\Users\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

/** CR-UJI-15: daftar pesanan admin — urutan kerja + filter tanggal diterima. */
class OrderListQueueTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow(Carbon::parse('2026-12-11 05:00', 'UTC')); // 12:00 WIB
        $this->actingAs(User::factory()->admin()->create());
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function order(string $createdUtc, array $attributes = []): Order
    {
        return Order::factory()->create(['created_at' => Carbon::parse($createdUtc, 'UTC')] + $attributes);
    }

    public function test_work_order_puts_urgent_and_oldest_active_orders_first(): void
    {
        $done = $this->order('2026-12-01 03:00', ['service_status' => ServiceStatus::Selesai]);
        $ready = $this->order('2026-12-02 03:00', ['service_status' => ServiceStatus::SiapDiambil]);
        $oldNormal = $this->order('2026-12-03 03:00');
        $newNormal = $this->order('2026-12-10 03:00');
        $waiting = $this->order('2026-12-09 03:00', ['service_mode' => ServiceMode::Ditunggu]);
        $high = $this->order('2026-12-10 04:00', ['priority' => Priority::Tinggi]);

        $this->get(route('admin.pesanan'))->assertOk()
            ->assertSee('Urutan kerja')->assertSee('Mulai diagnosis')->assertSee('sudah 8 hari')
            ->assertSeeInOrder([$high->order_number, $waiting->order_number, $oldNormal->order_number, $newNormal->order_number, $ready->order_number, $done->order_number]);

        $this->get(route('admin.pesanan', ['urut' => 'terbaru']))->assertOk()
            ->assertSeeInOrder([$high->order_number, $newNormal->order_number, $waiting->order_number, $oldNormal->order_number]);
    }

    public function test_date_filter_today_yesterday_and_range_follow_jakarta_days(): void
    {
        $today = $this->order('2026-12-10 18:00'); // 11 Des 01:00 WIB
        $yesterday = $this->order('2026-12-10 16:00'); // 10 Des 23:00 WIB
        $old = $this->order('2026-12-01 03:00');

        $this->get(route('admin.pesanan', ['periode' => 'hari_ini']))->assertOk()
            ->assertSee($today->order_number)->assertDontSee($yesterday->order_number)->assertDontSee($old->order_number)
            ->assertSee('diterima hari ini');
        $this->get(route('admin.pesanan', ['periode' => 'kemarin']))
            ->assertSee($yesterday->order_number)->assertDontSee($today->order_number);
        $this->get(route('admin.pesanan', ['periode' => 'rentang', 'dari' => '2026-12-01', 'sampai' => '2026-12-10']))
            ->assertSee($yesterday->order_number)->assertSee($old->order_number)->assertDontSee($today->order_number);
        // Rentang tidak valid → semua tanggal.
        $this->get(route('admin.pesanan', ['periode' => 'rentang', 'dari' => '2026-12-10', 'sampai' => '2026-12-01']))
            ->assertSee($today->order_number)->assertSee($old->order_number);
    }
}
