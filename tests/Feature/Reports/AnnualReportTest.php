<?php

namespace Tests\Feature\Reports;

use App\Modules\Orders\Enums\ServiceStatus;
use App\Modules\Orders\Models\Order;
use App\Modules\Payments\Models\Payment;
use App\Modules\Users\Models\User;
use App\Support\Branches\Branch;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * Slice 8B — laporan tahunan: tahun berjalan vs sebelumnya per bulan (§16.13, §16.16 #16).
 */
class AnnualReportTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->admin = User::factory()->admin()->create();
        $this->actingAs($this->admin);
    }

    private function completedPaidOrder(string $jakarta, int $amount): void
    {
        $this->travelTo(CarbonImmutable::parse($jakarta, 'Asia/Jakarta'));
        $order = Order::factory()->create();
        $order->statusHistories()->create(['from_status' => ServiceStatus::SiapDiambil, 'to_status' => ServiceStatus::Selesai, 'changed_by' => $this->admin->id]);
        $order->forceFill(['service_status' => ServiceStatus::Selesai])->save();
        Payment::query()->create([
            'order_id' => $order->id, 'type' => 'pembayaran', 'method' => 'tunai', 'amount' => $amount,
            'paid_at' => now(), 'recorded_by' => $this->admin->id, 'submission_token' => (string) Str::uuid(),
        ]);
    }

    public function test_months_compare_current_year_with_previous_and_old_data_stays(): void
    {
        $this->completedPaidOrder('2025-03-10 10:00', 300000);
        $this->completedPaidOrder('2026-03-05 10:00', 500000);
        $this->completedPaidOrder('2026-11-20 10:00', 200000);
        $this->completedPaidOrder('2025-12-15 10:00', 999000); // Desember tahun lalu

        // Cabang lain tidak ikut.
        $this->actingAs(User::factory()->admin()->forBranch(Branch::factory()->create(['code' => 'NS02']))->create());
        $this->completedPaidOrder('2026-03-06 10:00', 777000);
        $this->actingAs($this->admin);

        $this->travelTo(CarbonImmutable::parse('2026-12-02 12:00', 'Asia/Jakarta'));
        $response = $this->get(route('admin.laporan.tahunan'))->assertOk()->assertViewIs('admin.laporan.tahunan');
        $report = $response->viewData('report');

        $this->assertSame(2026, $report['year']);
        $this->assertSame(500000, $report['months'][2]['current']['cash']);
        $this->assertSame(300000, $report['months'][2]['previous']['cash']);
        $this->assertSame(1, $report['months'][2]['current']['completed']);
        $this->assertSame(700000, $report['totals']['current']['cash']);
        $this->assertSame(1299000, $report['totals']['previous']['cash']);
        // S/d bulan ini (Jan–Des 2026 vs Jan–Des 2025 karena sekarang Desember).
        $this->assertSame(12, $report['ytd']['months']);
        $response->assertSee('data-ytd="cash">Rp 700.000<', false);

        // Tahun lalu tetap bisa dibuka (data lama tidak dihapus); tahun masa depan → tahun ini.
        $last = $this->get(route('admin.laporan.tahunan', ['tahun' => 2025]))->viewData('report');
        $this->assertSame(1299000, $last['totals']['current']['cash']);
        $this->assertNull($last['ytd']);
        $this->assertSame(2026, $this->get(route('admin.laporan.tahunan', ['tahun' => 2030]))->viewData('report')['year']);
    }
}
