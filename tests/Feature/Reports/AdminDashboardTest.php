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
 * Slice 8A — dashboard Admin dari DB (FR-ADM-DSH-01..07, §14.2.3; AT-17, AT-38).
 */
class AdminDashboardTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->admin = User::factory()->admin()->create();
        $this->actingAs($this->admin);
    }

    private function at(string $jakarta): void
    {
        $this->travelTo(CarbonImmutable::parse($jakarta, 'Asia/Jakarta'));
    }

    private function move(Order $order, ServiceStatus $to): void
    {
        $order->statusHistories()->create(['from_status' => $order->service_status, 'to_status' => $to, 'changed_by' => $this->admin->id]);
        $order->forceFill(['service_status' => $to])->save();
    }

    private function newOrder(): Order
    {
        $order = Order::factory()->create();
        $order->statusHistories()->create(['from_status' => null, 'to_status' => ServiceStatus::BaruDicatat, 'changed_by' => $this->admin->id]);

        return $order->fresh();
    }

    private function pay(Order $order, int $amount, string $type = 'pembayaran', string $paidAt = 'now'): void
    {
        Payment::query()->create([
            'order_id' => $order->id, 'type' => $type, 'method' => 'tunai', 'amount' => $amount,
            'paid_at' => CarbonImmutable::parse($paidAt, 'Asia/Jakarta')->utc(), 'recorded_by' => $this->admin->id,
            'submission_token' => (string) Str::uuid(),
        ]);
    }

    private function dashboard(array $query = []): string
    {
        return $this->get(route('admin.dashboard', $query))->assertOk()->assertViewIs('admin.dashboard')->getContent();
    }

    public function test_status_cards_count_events_and_snapshot_from_history_timestamps(): void
    {
        $this->at('2026-11-10 10:00');
        $order = $this->newOrder();
        $this->move($order, ServiceStatus::DalamPemeriksaan);

        $this->at('2026-11-12 09:00');
        $this->move($order, ServiceStatus::DalamPerbaikan);

        $this->at('2026-11-20 15:00');
        $this->move($order, ServiceStatus::SiapDiambil);
        $this->move($order, ServiceStatus::Selesai);

        // Cabang lain tidak ikut terhitung.
        $this->actingAs(User::factory()->admin()->forBranch(Branch::factory()->create(['code' => 'NS02']))->create());
        $this->at('2026-11-10 11:00');
        $this->newOrder();
        $this->actingAs($this->admin);

        $this->at('2026-12-02 12:00');
        $range = fn (string $from, string $to) => ['periode' => 'rentang', 'dari' => $from, 'sampai' => $to];

        $html = $this->dashboard($range('2026-11-10', '2026-11-10'));
        $this->assertStringContainsString('data-card="received">1<', $html);
        $this->assertStringContainsString('data-card="dalam_pemeriksaan">1<', $html);
        $this->assertStringContainsString('data-card="dalam_perbaikan">0<', $html);
        $this->assertStringContainsString('data-card="in_progress">1<', $html);
        $this->assertStringContainsString('data-card="completed">0<', $html);

        // Periode lampau tetap menunjukkan posisi saat itu walau status sekarang Selesai (AT-17).
        $html = $this->dashboard($range('2026-11-11', '2026-11-12'));
        $this->assertStringContainsString('data-card="received">0<', $html);
        $this->assertStringContainsString('data-card="dalam_pemeriksaan">0<', $html);
        $this->assertStringContainsString('data-card="dalam_perbaikan">1<', $html);

        $html = $this->dashboard($range('2026-11-20', '2026-11-20'));
        $this->assertStringContainsString('data-card="completed">1<', $html);
        $this->assertStringContainsString('data-card="siap_diambil">0<', $html);

        $this->assertStringContainsString('data-card="received">0<', $this->dashboard());
    }

    public function test_cash_income_uses_paid_date_includes_dp_and_separates_refund(): void
    {
        $this->at('2026-12-02 12:00');
        $order = $this->newOrder();
        $this->pay($order, 100000, paidAt: '2026-12-02 08:00');            // DP hari ini
        $this->pay($order, 200000, paidAt: '2026-12-01 23:30');            // kemarin (WIB)
        $this->pay($order, 50000, 'refund', '2026-12-02 10:00');

        $html = $this->dashboard();
        $this->assertStringContainsString('data-cash="gross">Rp 100.000<', $html);
        $this->assertStringContainsString('data-cash="refund">Rp 50.000<', $html);
        $this->assertStringContainsString('data-cash="net">Rp 50.000<', $html);

        $html = $this->dashboard(['periode' => 'kemarin']);
        $this->assertStringContainsString('data-cash="gross">Rp 200.000<', $html);
        $this->assertStringContainsString('data-cash="net">Rp 200.000<', $html);

        $this->assertStringContainsString('data-cash="net">Rp 250.000<', $this->dashboard(['periode' => '7_hari']));
    }

    public function test_latest_orders_show_undecided_cost_and_search_is_independent_of_period(): void
    {
        $this->at('2026-11-01 10:00');
        $old = $this->newOrder();
        $this->at('2026-12-02 12:00');
        $this->newOrder();

        // Periode Hari Ini, tetapi tabel tetap menampilkan pesanan lama yang dicari (FR-ADM-DSH-06).
        $response = $this->get(route('admin.dashboard', ['periode' => 'hari_ini', 'q' => $old->order_number]))->assertOk();
        $response->assertSee('data-latest-order="'.$old->order_number.'"', false);
        $this->assertSame(1, $response->viewData('latest')->total());
        $response->assertSee('Belum Ditentukan');
        $this->assertStringNotContainsString('data-total>Rp 0<', $response->getContent());

        // Periode tidak valid → Hari Ini; rentang terbalik → Hari Ini.
        $this->assertSame('hari_ini', $this->get(route('admin.dashboard', ['periode' => 'abc']))->viewData('period')->preset);
        $this->assertSame('hari_ini', $this->get(route('admin.dashboard', ['periode' => 'rentang', 'dari' => '2026-12-02', 'sampai' => '2026-11-01']))->viewData('period')->preset);

        $this->actingAs(User::factory()->teknisi()->create());
        $this->get(route('admin.dashboard'))->assertForbidden();
    }
}
