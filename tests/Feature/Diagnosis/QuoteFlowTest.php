<?php

namespace Tests\Feature\Diagnosis;

use App\Modules\Diagnosis\Enums\QuoteStatus;
use App\Modules\Diagnosis\Models\Diagnosis;
use App\Modules\Diagnosis\Models\Quote;
use App\Modules\Diagnosis\Models\QuoteDecision;
use App\Modules\Diagnosis\Services\DiagnosisWorkflow;
use App\Modules\Orders\Enums\ServiceStatus;
use App\Modules\Orders\Models\Order;
use App\Modules\Orders\Services\AssignmentService;
use App\Modules\Orders\Services\StatusTransitionService;
use App\Modules\Users\Models\User;
use App\Support\Branches\Branch;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use LogicException;
use Tests\TestCase;

/**
 * Slice 3B — penawaran & keputusan pelanggan (§16.5, §9.1; keputusan 1a–5a 2 Des 2026).
 */
class QuoteFlowTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private User $technician;

    protected function setUp(): void
    {
        parent::setUp();

        $this->admin = User::factory()->admin()->create(['name' => 'Admin ITC']);
        $this->technician = User::factory()->teknisi()->create();
        $this->actingAs($this->admin);
    }

    /** Pesanan Dalam Pemeriksaan dengan diagnosis Disetujui (total 850.000, 2 jam, 1 sparepart manual). */
    private function orderWithApprovedDiagnosis(): Order
    {
        $order = Order::factory()->create();
        app(AssignmentService::class)->assign($order, $this->technician, $this->admin);
        $order = app(StatusTransitionService::class)->transitionByDiagnosis($order->fresh(), ServiceStatus::DalamPemeriksaan, $this->admin);

        $workflow = app(DiagnosisWorkflow::class);
        $diagnosis = $workflow->start($order, $this->technician);
        $diagnosis = $workflow->submit($order, [
            'findings' => 'LCD retak', 'recommendation' => 'Ganti LCD', 'estimated_total' => 850000, 'estimated_duration' => '2 jam',
            'parts' => [['manual_name' => 'LCD iPhone 11 OLED', 'quantity' => 1]],
        ], $diagnosis->lock_version, $this->technician);
        $workflow->approve($order, $diagnosis->lock_version, $this->admin);

        return $order->fresh();
    }

    private function send(Order $order, string $total = '850.000', string $duration = '2 jam', ?string $token = null): TestResponse
    {
        return $this->post(route('admin.penawaran.kirim', $order), [
            'total' => $total, 'duration' => $duration, 'submission_token' => $token ?? (string) Str::uuid(),
        ]);
    }

    public function test_send_requires_approved_diagnosis(): void
    {
        $order = Order::factory()->create();
        app(AssignmentService::class)->assign($order, $this->technician, $this->admin);
        $order = app(StatusTransitionService::class)->transitionByDiagnosis($order->fresh(), ServiceStatus::DalamPemeriksaan, $this->admin);

        $this->send($order)->assertSessionHasErrors('quote');
        $this->assertSame(0, Quote::query()->count());
        $this->assertSame(ServiceStatus::DalamPemeriksaan, $order->fresh()->service_status);
    }

    public function test_send_opens_whatsapp_and_moves_order_to_waiting_approval(): void
    {
        $order = $this->orderWithApprovedDiagnosis();
        $this->get(route('admin.diagnosis.show', $order))->assertOk()->assertSee('Kirim via WhatsApp')->assertSee('value="850000"', false);

        $response = $this->send($order, 'Rp 800.000', '3 jam');

        $location = $response->headers->get('Location');
        $this->assertStringStartsWith('https://wa.me/'.ltrim($order->customer->phone, '+').'?text=', $location);
        $text = rawurldecode(Str::after($location, '?text='));
        $this->assertStringContainsString($order->order_number, $text);
        $this->assertStringContainsString('Total biaya: Rp 800.000', $text);
        $this->assertStringContainsString('- LCD iPhone 11 OLED x1', $text);
        $this->assertStringContainsString('Estimasi pengerjaan: 3 jam', $text);

        $quote = Quote::query()->sole();
        $this->assertSame([1, 800000, QuoteStatus::Terkirim], [$quote->version_number, $quote->total, $quote->status]);
        $order->refresh();
        $this->assertSame(ServiceStatus::MenungguPersetujuan, $order->service_status);
        $this->assertSame('Penawaran versi 1 dikirim (Rp 800.000).', $order->statusHistories()->latest('id')->value('note'));

        // Diagnosis terkunci: sudah lewat Dalam Pemeriksaan.
        $this->post(route('admin.diagnosis.revisi', $order), ['lock_version' => Diagnosis::query()->sole()->lock_version, 'note' => 'x'])
            ->assertSessionHasErrors('diagnosis');
    }

    public function test_double_submit_creates_one_quote(): void
    {
        $order = $this->orderWithApprovedDiagnosis();
        $token = (string) Str::uuid();

        $this->send($order, token: $token);
        $this->send($order, token: $token)->assertRedirect();

        $this->assertSame(1, Quote::query()->count());
    }

    public function test_new_version_replaces_pending_and_decision_binds_to_version(): void
    {
        $order = $this->orderWithApprovedDiagnosis();
        $this->send($order, '850000');
        $this->send($order, '900000');

        $v1 = Quote::query()->where('version_number', 1)->sole();
        $v2 = Quote::query()->where('version_number', 2)->sole();
        $this->assertSame(QuoteStatus::Diganti, $v1->status);
        $this->assertSame(QuoteStatus::Terkirim, $v2->status);
        $this->assertSame(850000, $v1->total);

        // Keputusan untuk versi lama ditolak.
        $this->post(route('admin.penawaran.keputusan', [$order, $v1]), ['decision' => 'setuju'])->assertSessionHasErrors('decision');

        $this->post(route('admin.penawaran.keputusan', [$order, $v2]), ['decision' => 'setuju'])->assertSessionHasNoErrors();

        $this->assertSame(QuoteStatus::Disetujui, $v2->fresh()->status);
        $this->assertSame(ServiceStatus::DalamPerbaikan, $order->fresh()->service_status);
        $this->assertSame($this->admin->id, $v2->decision->recorded_by);

        // Tidak bisa diputuskan dua kali. Setelah disetujui, kirim lagi = penawaran revisi kerusakan
        // tambahan (Slice 5B, §16.6) yang wajib menjelaskan tambahannya di catatan.
        $this->post(route('admin.penawaran.keputusan', [$order, $v2]), ['decision' => 'tolak', 'note' => 'x'])->assertSessionHasErrors('decision');
        $this->send($order)->assertSessionHasErrors('note');
        $this->assertSame(2, Quote::query()->count());

        $this->get(route('admin.diagnosis.show', $order))->assertOk()->assertSee('Diganti versi baru')->assertSee('Disetujui pelanggan');
        $this->get(route('admin.pesanan.show', $order))->assertOk()->assertSee('Dalam Perbaikan');
        $this->actingAs($this->technician)->get(route('teknisi.diagnosis.show', $order))->assertOk()->assertSee('Diagnosis Disetujui')->assertDontSee('Simpan Draft');
    }

    public function test_reject_requires_reason_and_cancels_order_without_fee(): void
    {
        $order = $this->orderWithApprovedDiagnosis();
        $this->send($order);
        $quote = Quote::query()->sole();

        $this->post(route('admin.penawaran.keputusan', [$order, $quote]), ['decision' => 'tolak'])->assertSessionHasErrors('note');
        $this->assertSame(ServiceStatus::MenungguPersetujuan, $order->fresh()->service_status);

        $this->post(route('admin.penawaran.keputusan', [$order, $quote]), ['decision' => 'tolak', 'note' => 'Terlalu mahal'])->assertSessionHasNoErrors();

        $order->refresh();
        $this->assertSame(ServiceStatus::Dibatalkan, $order->service_status);
        $this->assertNull($order->activeAssignment()->first());
        $this->assertStringContainsString('Terlalu mahal', $order->statusHistories()->latest('id')->value('note'));
        $this->assertSame(QuoteStatus::Ditolak, $quote->fresh()->status);

        $this->expectException(LogicException::class);
        QuoteDecision::query()->sole()->delete();
    }

    public function test_quote_transitions_are_not_available_as_manual_status_change(): void
    {
        $order = $this->orderWithApprovedDiagnosis();

        $this->post(route('admin.pesanan.status', $order), ['status' => 'menunggu_persetujuan'])->assertSessionHasErrors('status');
        $this->assertSame(ServiceStatus::DalamPemeriksaan, $order->fresh()->service_status);
    }

    public function test_other_branch_and_technician_cannot_send_or_decide(): void
    {
        $order = $this->orderWithApprovedDiagnosis();
        $this->send($order);
        $quote = Quote::query()->sole();

        $this->actingAs($this->technician)->post(route('admin.penawaran.keputusan', [$order, $quote]), ['decision' => 'setuju'])->assertForbidden();

        $serpong = Branch::factory()->create(['code' => 'NS02']);
        $this->actingAs(User::factory()->admin()->forBranch($serpong)->create())
            ->post(route('admin.penawaran.keputusan', [$order, $quote]), ['decision' => 'setuju'])->assertNotFound();

        $this->assertSame(QuoteStatus::Terkirim, $quote->fresh()->status);
    }
}
