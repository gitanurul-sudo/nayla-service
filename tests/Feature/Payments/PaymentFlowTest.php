<?php

namespace Tests\Feature\Payments;

use App\Modules\Diagnosis\Services\DiagnosisWorkflow;
use App\Modules\Diagnosis\Services\QuoteWorkflow;
use App\Modules\Orders\Enums\DeviceAccessMethod;
use App\Modules\Orders\Enums\ServiceStatus;
use App\Modules\Orders\Models\DeviceHandover;
use App\Modules\Orders\Models\Order;
use App\Modules\Orders\Services\AssignmentService;
use App\Modules\Orders\Services\DeviceAccessVault;
use App\Modules\Orders\Services\StatusTransitionService;
use App\Modules\Payments\Models\Payment;
use App\Modules\Repairs\Services\RepairWorkflow;
use App\Modules\Users\Models\User;
use App\Support\Audit\AuditLog;
use App\Support\Branches\Branch;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use LogicException;
use Tests\TestCase;

/**
 * Slice 6 — pembayaran, refund, serah terima, pembatalan saat perbaikan (§9.2, §14.3.6, §16.10,
 * §16.12; FR-ADM-STS-09..12, FR-PUB-12; AT-12, AT-14, AT-15; keputusan 1a–5a, 2 Des 2026).
 */
class PaymentFlowTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private User $technician;

    private int $seq = 0;

    protected function setUp(): void
    {
        parent::setUp();

        $this->admin = User::factory()->admin()->create();
        $this->technician = User::factory()->teknisi()->create();
        $this->actingAs($this->admin);
    }

    /** Pesanan Dalam Pemeriksaan dengan diagnosis disetujui (850.000). */
    private function examinedOrder(): Order
    {
        $order = Order::factory()->create(['order_number' => sprintf('NS01-2612-%04d', ++$this->seq)]);
        app(AssignmentService::class)->assign($order, $this->technician, $this->admin);
        $order = app(StatusTransitionService::class)->transition($order->fresh(), ServiceStatus::DalamPemeriksaan, $this->admin);
        $workflow = app(DiagnosisWorkflow::class);
        $d = $workflow->start($order, $this->technician);
        $d = $workflow->submit($order, ['findings' => 'LCD retak', 'recommendation' => 'Ganti', 'estimated_total' => 850000, 'estimated_duration' => '2 jam'], $d->lock_version, $this->technician);
        $workflow->approve($order, $d->lock_version, $this->admin);

        return $order->fresh();
    }

    private function quote(Order $order, string $decision = 'setuju', ?string $note = null): Order
    {
        $quotes = app(QuoteWorkflow::class);
        $quote = $quotes->send($order->fresh(), 850000, '2 jam', null, (string) Str::uuid(), $this->admin);
        $quotes->decide($order->fresh(), $quote, $decision, $note, $this->admin);

        return $order->fresh();
    }

    private function readyOrder(): Order
    {
        $order = $this->quote($this->examinedOrder());
        app(RepairWorkflow::class)->complete($order, null, $this->technician);
        app(RepairWorkflow::class)->markReady($order, $this->admin);

        return $order->fresh();
    }

    private function pay(Order $order, string $amount, array $extra = [], string $route = 'admin.pesanan.pembayaran'): TestResponse
    {
        return $this->post(route($route, $order), $extra + [
            'amount' => $amount,
            'method' => 'tunai',
            'paid_at' => now('Asia/Jakarta')->format('Y-m-d\TH:i'),
            'submission_token' => (string) Str::uuid(),
        ]);
    }

    private function handOver(Order $order, string $receiver = 'Bu Sari'): TestResponse
    {
        return $this->post(route('admin.pesanan.serah-terima', $order), [
            'receiver_name' => $receiver,
            'condition_note' => 'HP + charger',
            'handed_at' => now('Asia/Jakarta')->format('Y-m-d\TH:i'),
        ]);
    }

    public function test_dp_before_quote_then_partial_with_backdated_time_and_no_overpay(): void
    {
        $order = $this->examinedOrder();

        // DP sebelum penawaran disetujui: total belum ada → status DP.
        $this->pay($order, 'Rp 200.000', ['paid_at' => now('Asia/Jakarta')->subDay()->setTime(9, 30)->format('Y-m-d\TH:i'), 'method' => 'transfer'])
            ->assertSessionHasNoErrors();
        $this->get(route('admin.pesanan.show', $order))->assertSee('data-billing-status>DP<', false)->assertSee('CATAT DP');

        // AT-14: tanggal sesuai uang diterima (WIB → UTC).
        $this->assertSame(now('Asia/Jakarta')->subDay()->setTime(9, 30)->utc()->format('Y-m-d H:i'), Payment::query()->sole()->paid_at->format('Y-m-d H:i'));

        $order = $this->quote($order);
        $this->get(route('admin.pesanan.show', $order))
            ->assertSee('data-billing-status>DP / Sebagian<', false)
            ->assertSee('data-billing-remaining>Rp 650.000<', false);

        $this->pay($order, '700000')->assertSessionHasErrors('amount');
        $this->pay($order, '100000', ['paid_at' => now('Asia/Jakarta')->addDay()->format('Y-m-d\TH:i')])->assertSessionHasErrors('paid_at');

        $token = (string) Str::uuid();
        $this->pay($order, '100000', ['submission_token' => $token]);
        $this->pay($order, '100000', ['submission_token' => $token]);
        $this->assertSame(2, Payment::query()->count());
        $this->assertSame(2, AuditLog::query()->where('action', 'payment.recorded')->where('subject_id', $order->id)->count());
    }

    public function test_handover_requires_full_payment_then_completes_order(): void
    {
        $order = $this->readyOrder();
        app(DeviceAccessVault::class)->record($order, DeviceAccessMethod::Pin, '739184', $this->admin->id);

        // Siap Diambil ≠ Selesai; belum lunas → serah terima ditolak (1a, AT-15).
        $this->get(route('admin.pesanan.show', $order))->assertSee('data-handover-blocked', false);
        $this->handOver($order)->assertSessionHasErrors('receiver_name');
        $this->pay($order, '500000');
        $this->handOver($order)->assertSessionHasErrors('receiver_name');
        $this->assertSame(ServiceStatus::SiapDiambil, $order->fresh()->service_status);

        // Lunas tapi belum diserahkan → tetap Siap Diambil.
        $this->pay($order, '350000')->assertSessionHasNoErrors();
        $this->assertSame(ServiceStatus::SiapDiambil, $order->fresh()->service_status);

        $this->handOver($order, '  Bu   Sari ')->assertSessionHasNoErrors();
        $order->refresh();
        $this->assertSame(ServiceStatus::Selesai, $order->service_status);
        $this->assertSame('Bu Sari', $order->handover->receiver_name);
        $this->assertSame(DeviceHandover::DIAMBIL, $order->handover->kind);
        $this->assertNull($order->deviceAccess()->value('secret'), 'Nilai akses dihapus setelah serah terima (§16.12).');
        $this->assertTrue(AuditLog::query()->where('action', 'handover.recorded')->exists());

        $this->handOver($order)->assertSessionHasErrors('receiver_name');
        $this->pay($order, '1000')->assertSessionHasErrors('amount');
        $this->get(route('admin.pesanan.show', $order))->assertOk()->assertSee('data-handover', false)->assertSee('HP + charger');
    }

    public function test_refund_needs_reason_and_reduces_net(): void
    {
        $order = $this->quote($this->examinedOrder());
        $this->pay($order, '850000');

        $this->pay($order, '50000', ['note' => ''], 'admin.pesanan.refund')->assertSessionHasErrors('note');
        $this->pay($order, '900000', ['note' => 'x'], 'admin.pesanan.refund')->assertSessionHasErrors('amount');
        $this->pay($order, '50000', ['note' => 'Diskon pelanggan lama'], 'admin.pesanan.refund')->assertSessionHasNoErrors();

        $this->get(route('admin.pesanan.show', $order))
            ->assertSee('data-billing-net>Rp 800.000', false)
            ->assertSee('data-billing-remaining>Rp 50.000<', false);
        $this->assertTrue(AuditLog::query()->where('action', 'payment.refunded')->exists());
    }

    public function test_rejected_quote_with_dp_shows_refund_due_and_device_return(): void
    {
        $order = $this->examinedOrder();
        $this->pay($order, '200000');
        $order = $this->quote($order, 'tolak', 'Terlalu mahal');
        $this->assertSame(ServiceStatus::Dibatalkan, $order->service_status);

        // DEC-24: DP dikembalikan penuh; AT-12: HP belum kembali sampai serah terima.
        $this->get(route('admin.pesanan.show', $order))
            ->assertSee('data-refund-due', false)->assertSee('Rp 200.000 harus dikembalikan')
            ->assertSee('data-device-not-returned', false)->assertSee('CATAT PENGEMBALIAN HP');

        $this->pay($order, '200000', ['note' => 'DP dikembalikan, batal'], 'admin.pesanan.refund')->assertSessionHasNoErrors();
        $this->handOver($order)->assertSessionHasNoErrors();

        $this->assertSame(DeviceHandover::DIKEMBALIKAN, $order->fresh()->handover->kind);
        $this->assertSame(ServiceStatus::Dibatalkan, $order->fresh()->service_status);
        $this->get(route('admin.pesanan.show', $order))->assertDontSee('data-refund-due', false)->assertDontSee('data-device-not-returned', false);
    }

    public function test_cancel_during_repair_requires_fee_set_by_admin(): void
    {
        $order = $this->quote($this->examinedOrder());
        $this->pay($order, '300000');
        $cancel = fn (?string $fee) => $this->post(route('admin.pesanan.status', $order), array_filter([
            'status' => 'dibatalkan', 'note' => 'Pelanggan minta batal', 'cancellation_fee' => $fee,
        ], fn ($v) => $v !== null));

        $this->get(route('admin.pesanan.show', $order))->assertSee('Biaya yang tetap ditagih');
        $cancel(null)->assertSessionHasErrors('cancellation_fee');
        $this->assertSame(ServiceStatus::DalamPerbaikan, $order->fresh()->service_status);

        $cancel('Rp 200.000')->assertSessionHasNoErrors();
        $order->refresh();
        $this->assertSame(ServiceStatus::Dibatalkan, $order->service_status);
        $this->assertSame(200000, $order->cancellation_fee);
        $this->assertNull($order->activeAssignment);
        $this->assertStringContainsString('biaya tetap ditagih Rp 200.000', $order->statusHistories()->latest('id')->value('note'));

        // Tanpa rumus: kelebihan bayar ditampilkan, Admin yang mencatat refund.
        $this->get(route('admin.pesanan.show', $order))
            ->assertSee('data-billing-total>Rp 200.000<', false)
            ->assertSee('Rp 100.000 harus dikembalikan');
    }

    public function test_customer_tracking_shows_payment_status_and_remaining_only(): void
    {
        $order = $this->quote($this->examinedOrder());
        $this->pay($order, '200000', ['method' => 'qris', 'note' => 'catatan rahasia']);

        auth()->logout();
        $wa4 = substr(preg_replace('/\D+/', '', $order->customer->phone), -4);
        $this->post(route('customer.status.cek'), ['nomor_nota' => $order->order_number, 'wa4' => $wa4]);
        $this->get(route('customer.status.hasil'))->assertOk()
            ->assertSee('data-public-payment-status>DP / Sebagian<', false)
            ->assertSee('data-public-remaining>Rp 650.000<', false)
            ->assertDontSee('QRIS')
            ->assertDontSee('catatan rahasia');
    }

    public function test_access_is_admin_of_branch_only_and_ledger_is_append_only(): void
    {
        $order = $this->quote($this->examinedOrder());

        $this->actingAs($this->technician);
        $this->pay($order, '1000')->assertForbidden();
        $this->handOver($order)->assertForbidden();

        $serpong = Branch::factory()->create(['code' => 'NS02']);
        $this->actingAs(User::factory()->admin()->forBranch($serpong)->create());
        $this->pay($order, '1000')->assertNotFound();

        $this->actingAs($this->admin);
        $this->pay($order, '1000');
        $this->assertSame(1, Payment::query()->count());

        $this->expectException(LogicException::class);
        Payment::query()->sole()->delete();
    }
}
