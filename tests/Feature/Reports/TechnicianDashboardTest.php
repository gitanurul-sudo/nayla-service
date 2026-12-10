<?php

namespace Tests\Feature\Reports;

use App\Modules\Diagnosis\Services\DiagnosisWorkflow;
use App\Modules\Orders\Enums\ServiceStatus;
use App\Modules\Orders\Models\Order;
use App\Modules\Orders\Services\AssignmentService;
use App\Modules\Orders\Services\StatusTransitionService;
use App\Modules\Users\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Slice 8A — kartu & grafik dashboard Teknisi dari DB (FR-TEK-DSH-02/05/06/07).
 */
class TechnicianDashboardTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private User $technician;

    protected function setUp(): void
    {
        parent::setUp();
        $this->admin = User::factory()->admin()->create();
        $this->technician = User::factory()->teknisi()->create();
        $this->actingAs($this->admin);
    }

    private function inspecting(): Order
    {
        $order = Order::factory()->create();
        app(AssignmentService::class)->assign($order, $this->technician, $this->admin);

        return app(StatusTransitionService::class)->transitionByDiagnosis($order->fresh(), ServiceStatus::DalamPemeriksaan, $this->admin);
    }

    private function submit(Order $order): int
    {
        $workflow = app(DiagnosisWorkflow::class);
        $diagnosis = $workflow->start($order, $this->technician);
        $diagnosis = $workflow->submit($order, [
            'findings' => 'Konektor rusak', 'recommendation' => 'Ganti konektor', 'estimated_total' => 150000,
            'estimated_duration' => '1 jam', 'parts' => [],
        ], $diagnosis->lock_version, $this->technician);

        return $diagnosis->lock_version;
    }

    public function test_cards_and_weekly_chart_come_from_database(): void
    {
        $this->inspecting();                                   // perlu diagnosis
        $this->submit($this->inspecting());                    // menunggu review
        $revise = $this->inspecting();
        app(DiagnosisWorkflow::class)->requestRevision($revise, 'Foto kurang jelas', $this->submit($revise), $this->admin);
        $repair = $this->inspecting();
        $repair->forceFill(['service_status' => ServiceStatus::DalamPerbaikan])->save();

        // Pesanan tanpa penugasan ke akun ini tidak dihitung.
        Order::factory()->create();

        $this->actingAs($this->technician);
        $html = $this->get(route('teknisi.dashboard'))->assertOk()->getContent();

        $this->assertStringContainsString('data-count="active">4<', $html);
        $this->assertStringContainsString('data-count="need_diagnosis">1<', $html);
        $this->assertStringContainsString('data-count="awaiting_review">1<', $html);
        $this->assertStringContainsString('data-count="needs_revision">1<', $html);
        $this->assertStringContainsString('data-count="in_repair">1<', $html);
        $this->assertStringContainsString('data-count="finished">0<', $html);
        $this->assertStringNotContainsString('Rata-rata Diagnosis', $html);

        // Dua diagnosis dikirim hari ini (termasuk yang kemudian diminta revisi).
        $today = now(config('orders.number_timezone'))->toDateString();
        $this->assertStringContainsString('data-day="'.$today.'">2<', $html);
    }
}
