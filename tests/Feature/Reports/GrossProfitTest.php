<?php

namespace Tests\Feature\Reports;

use App\Modules\Customers\Models\Customer;
use App\Modules\Diagnosis\Services\DiagnosisWorkflow;
use App\Modules\Diagnosis\Services\QuoteWorkflow;
use App\Modules\Inventory\Models\SparePart;
use App\Modules\Inventory\Models\SparePartCategory;
use App\Modules\Orders\Enums\ServiceStatus;
use App\Modules\Orders\Models\Order;
use App\Modules\Orders\Services\AssignmentService;
use App\Modules\Orders\Services\StatusTransitionService;
use App\Modules\Repairs\Services\RepairWorkflow;
use App\Modules\Reports\Support\CsvExport;
use App\Modules\Users\Models\User;
use App\Support\Audit\AuditLog;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * Slice 8B — laporan keuangan: laba kotor per pesanan Selesai, kas, ekspor CSV & cetak
 * (FR-ADM-REP-01..07, §15; AT-35, AT-36, AT-37; OD-11 tanggal Selesai, OD-25 CSV + cetak).
 */
class GrossProfitTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private User $technician;

    private SparePart $lcd;

    private int $seq = 0;

    protected function setUp(): void
    {
        parent::setUp();
        $this->admin = User::factory()->admin()->create();
        $this->technician = User::factory()->teknisi()->create();
        $this->actingAs($this->admin);

        $this->lcd = SparePart::query()->create([
            'spare_part_category_id' => SparePartCategory::query()->where('name', 'LCD/Layar')->value('id'),
            'name' => 'LCD iPhone 11', 'min_stock' => 3, 'is_active' => true,
        ]);
        $this->purchase(450000);
    }

    private function purchase(int $unitCost, int $qty = 2): void
    {
        $this->post(route('admin.pembelian.store'), [
            'purchased_on' => now('Asia/Jakarta')->toDateString(),
            'items' => [['spare_part_id' => $this->lcd->id, 'quantity' => $qty, 'unit_cost' => (string) $unitCost]],
            'submission_token' => (string) Str::uuid(),
        ])->assertSessionHasNoErrors();
    }

    /** Pesanan berbayar 850.000 dengan 1 LCD terpakai, sampai Siap Diambil. */
    private function readyOrder(?Customer $customer = null): Order
    {
        $order = Order::factory()->create(['order_number' => sprintf('NS01-2611-%04d', ++$this->seq)] + ($customer ? ['customer_id' => $customer->id] : []));
        app(AssignmentService::class)->assign($order, $this->technician, $this->admin);
        $order = app(StatusTransitionService::class)->transition($order->fresh(), ServiceStatus::DalamPemeriksaan, $this->admin);
        $workflow = app(DiagnosisWorkflow::class);
        $d = $workflow->start($order, $this->technician);
        $d = $workflow->submit($order, [
            'findings' => 'LCD bergaris', 'recommendation' => 'Ganti LCD', 'estimated_total' => 850000, 'estimated_duration' => '2 jam',
            'parts' => [['spare_part_id' => $this->lcd->id, 'quantity' => 1]],
        ], $d->lock_version, $this->technician);
        $workflow->approve($order, $d->lock_version, $this->admin);

        $quotes = app(QuoteWorkflow::class);
        $quote = $quotes->send($order->fresh(), 850000, '2 jam', null, (string) Str::uuid(), $this->admin);
        $quotes->decide($order->fresh(), $quote, 'setuju', null, $this->admin);

        $this->post(route('admin.pesanan.pemakaian', $order), [
            'items' => [['spare_part_id' => $this->lcd->id, 'quantity' => 1]], 'batch_token' => (string) Str::uuid(),
        ])->assertSessionHasNoErrors();
        app(RepairWorkflow::class)->complete($order->fresh(), null, $this->technician);
        app(RepairWorkflow::class)->markReady($order->fresh(), $this->admin);

        $this->post(route('admin.pesanan.pembayaran', $order), [
            'amount' => '850000', 'method' => 'tunai', 'paid_at' => now('Asia/Jakarta')->format('Y-m-d\TH:i'), 'submission_token' => (string) Str::uuid(),
        ])->assertSessionHasNoErrors();

        return $order->fresh();
    }

    private function handOver(Order $order): void
    {
        $this->post(route('admin.pesanan.serah-terima', $order), [
            'receiver_name' => 'Bu Sari', 'handed_at' => now('Asia/Jakarta')->format('Y-m-d\TH:i'), 'warranty' => [],
        ])->assertSessionHasNoErrors();
        $this->assertSame(ServiceStatus::Selesai, $order->fresh()->service_status);
    }

    public function test_gross_profit_counts_completed_orders_with_cost_snapshot_and_no_operating_costs(): void
    {
        $done = $this->readyOrder();
        $this->handOver($done);
        $this->readyOrder(); // lunas tapi belum diserahkan → belum Selesai, tidak dihitung laba (OD-11)

        // AT-36: harga modal naik setelahnya tidak mengubah laba pesanan lama.
        $this->purchase(500000);

        $response = $this->get(route('admin.laporan'))->assertOk()->assertViewIs('admin.laporan');
        $html = $response->getContent();
        $this->assertStringContainsString('data-profit="completed">1<', $html);
        $this->assertStringContainsString('data-profit="revenue">Rp 850.000<', $html);
        $this->assertStringContainsString('data-profit="cost">Rp 450.000<', $html);
        // AT-37: laba = harga − modal, tanpa potongan gaji/operasional.
        $this->assertStringContainsString('data-profit="profit">Rp 400.000<', $html);
        $this->assertStringContainsString('data-transaction="'.$done->order_number.'"', $html);
        // Pemasukan kas terpisah: dua pesanan sudah bayar → 1.700.000.
        $this->assertStringContainsString('data-cash="net">Rp 1.700.000<', $html);

        $today = now('Asia/Jakarta')->toDateString();
        $response->assertSee('data-bucket="'.$today.'">1700000<', false);
        $this->get(route('admin.laporan', ['grafik' => 'laba']))->assertSee('data-bucket="'.$today.'">400000<', false);

        // Periode lain kosong; skala bulanan dipaksa untuk rentang panjang.
        $this->assertStringContainsString('data-profit="completed">0<', $this->get(route('admin.laporan', ['periode' => 'kemarin']))->getContent());
        $this->assertSame('bulanan', $this->get(route('admin.laporan', ['periode' => 'rentang', 'dari' => '2025-01-01', 'sampai' => '2026-12-02', 'skala' => 'harian']))->viewData('scale'));

        // Inventori: stok terkini 2 + 2 − 2 = 2, ≤ minimum 3 → menipis; nilai 2 × 500.000.
        $this->assertStringContainsString('data-inventory="low">1<', $html);
        $this->assertStringContainsString('data-inventory="value">Rp 1.000.000<', $html);
    }

    public function test_csv_exports_print_page_and_access(): void
    {
        $order = $this->readyOrder(Customer::factory()->create(['name' => '=HYPERLINK("x")']));
        $this->handOver($order);

        $csv = $this->get(route('admin.laporan.ekspor'))->assertOk()->streamedContent();
        $this->assertStringStartsWith("\xEF\xBB\xBF", $csv);
        $this->assertStringContainsString('"Tanggal selesai";"Nomor nota";', $csv);
        $this->assertStringContainsString($order->order_number.';"\'=HYPERLINK', $csv);
        $this->assertStringContainsString(';850000;450000;400000;Tidak', $csv);

        $kas = $this->get(route('admin.laporan.ekspor', ['jenis' => 'kas']))->assertOk()->streamedContent();
        $this->assertStringContainsString($order->order_number.';Pembayaran;Tunai;850000', $kas);

        $inventory = $this->get(route('admin.laporan.ekspor-inventori'))->assertOk()->streamedContent();
        $this->assertStringContainsString('"LCD iPhone 11";;LCD/Layar;1;0;3;450000;450000;Ya', $inventory);

        $this->get(route('admin.laporan.cetak'))->assertOk()
            ->assertSee('data-print="profit">Rp 400.000<', false)
            ->assertSee($order->order_number);

        $this->assertSame(
            ['report.exported', 'report.exported', 'report.inventory_exported', 'report.printed'],
            AuditLog::query()->where('action', 'like', 'report.%')->orderBy('id')->pluck('action')->all(),
        );
        $this->assertSame("'-1+1", CsvExport::cell('-1+1'));
        $this->assertSame(-5000, CsvExport::cell(-5000));

        $this->actingAs($this->technician);
        foreach (['admin.laporan', 'admin.laporan.tahunan', 'admin.laporan.cetak', 'admin.laporan.ekspor', 'admin.laporan.ekspor-inventori'] as $name) {
            $this->get(route($name))->assertForbidden();
        }
    }
}
