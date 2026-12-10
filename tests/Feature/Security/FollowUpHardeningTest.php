<?php

namespace Tests\Feature\Security;

use App\Modules\Consultations\Models\Consultation;
use App\Modules\Diagnosis\Services\DiagnosisWorkflow;
use App\Modules\Diagnosis\Services\QuoteWorkflow;
use App\Modules\Orders\Enums\DeviceAccessMethod;
use App\Modules\Orders\Enums\ServiceStatus;
use App\Modules\Orders\Models\Order;
use App\Modules\Orders\OrdersServiceProvider;
use App\Modules\Orders\Services\AssignmentService;
use App\Modules\Orders\Services\DeviceAccessVault;
use App\Modules\Orders\Services\StatusTransitionService;
use App\Modules\Users\Models\User;
use App\Support\Audit\AuditLog;
use App\Support\Audit\SecurityAudit;
use App\Support\Branches\Branch;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * Follow-up keamanan & kerapian setelah Slice 3 (2 Des 2026):
 * throttle lihat nilai akses, audit diagnosis/penawaran, halaman Audit Log, foto konsultasi yatim.
 */
class FollowUpHardeningTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        $this->admin = User::factory()->admin()->create(['name' => 'Admin ITC']);
        $this->actingAs($this->admin);
    }

    public function test_device_access_reveal_is_throttled_per_account(): void
    {
        $order = Order::factory()->create();
        app(DeviceAccessVault::class)->record($order, DeviceAccessMethod::Pin, '739184', $this->admin->id);

        for ($i = 0; $i < OrdersServiceProvider::DEVICE_ACCESS_PER_MINUTE; $i++) {
            $this->postJson(route('admin.pesanan.akses', $order))->assertOk();
        }

        $this->postJson(route('admin.pesanan.akses', $order))->assertStatus(429);
        $this->assertSame(OrdersServiceProvider::DEVICE_ACCESS_PER_MINUTE, AuditLog::query()->count());

        // Akun lain punya jatah sendiri.
        $this->actingAs(User::factory()->admin()->create())->postJson(route('admin.pesanan.akses', $order))->assertOk();
    }

    public function test_diagnosis_and_quote_actions_are_audited_without_content(): void
    {
        $technician = User::factory()->teknisi()->create();
        $order = Order::factory()->create();
        app(AssignmentService::class)->assign($order, $technician, $this->admin);
        $order = app(StatusTransitionService::class)->transitionByDiagnosis($order->fresh(), ServiceStatus::DalamPemeriksaan, $this->admin);

        $workflow = app(DiagnosisWorkflow::class);
        $d = $workflow->start($order, $technician);
        $d = $workflow->saveDraft($order, ['findings' => 'RAHASIA-TEMUAN'], $d->lock_version, $technician);
        $d = $workflow->submit($order, ['findings' => 'RAHASIA-TEMUAN', 'recommendation' => 'Ganti', 'estimated_total' => 1000, 'estimated_duration' => '1 jam'], $d->lock_version, $technician);
        $d = $workflow->requestRevision($order, 'cek lagi', $d->lock_version, $this->admin);
        $d = $workflow->submit($order, ['findings' => 'RAHASIA-TEMUAN', 'recommendation' => 'Ganti', 'estimated_total' => 1000, 'estimated_duration' => '1 jam'], $d->lock_version, $technician);
        $d = $workflow->correct($order, ['findings' => 'RAHASIA-TEMUAN', 'recommendation' => 'Ganti', 'estimated_total' => 900, 'estimated_duration' => '1 jam'], $d->lock_version, $this->admin);
        $workflow->approve($order, $d->lock_version, $this->admin);

        $quotes = app(QuoteWorkflow::class);
        $quote = $quotes->send($order->fresh(), 900, '1 jam', null, (string) Str::uuid(), $this->admin);
        $quotes->decide($order->fresh(), $quote, 'setuju', null, $this->admin);

        $this->assertSame([
            'diagnosis.started', 'diagnosis.submitted', 'diagnosis.revision_requested', 'diagnosis.submitted',
            'diagnosis.corrected', 'diagnosis.approved', 'quote.sent', 'quote.accepted',
        ], AuditLog::query()->orderBy('id')->pluck('action')->all());
        $this->assertSame(['teknisi', 'admin'], AuditLog::query()->distinct()->orderByDesc('user_role')->pluck('user_role')->all());
        $this->assertStringNotContainsString('RAHASIA-TEMUAN', AuditLog::query()->get()->toJson());

        $this->get(route('admin.audit'))->assertOk()
            ->assertSee('Diagnosis dikirim ke Admin')
            ->assertSee('Pelanggan menyetujui penawaran')
            ->assertSee($order->order_number);
        $this->get(route('admin.audit', ['jenis' => 'quote']))->assertOk()
            ->assertSee('Penawaran dikirim')->assertDontSee('Diagnosis dimulai');
    }

    public function test_audit_log_page_is_branch_scoped_and_filters_by_date(): void
    {
        $serpong = Branch::factory()->create(['code' => 'NS02']);
        $mine = Order::factory()->create();
        $audit = app(SecurityAudit::class);

        Carbon::setTestNow('2026-11-10 03:00:00');
        $audit->record('device_access.viewed', 'order', $mine->id, $this->admin->branch_id, $this->admin);
        Carbon::setTestNow('2026-12-01 03:00:00');
        $audit->record('diagnosis.started', 'order', $mine->id, $this->admin->branch_id, $this->admin);
        $audit->record('quote.sent', 'order', 999999, $serpong->id, $this->admin);
        Carbon::setTestNow();

        $this->get(route('admin.audit'))->assertOk()
            ->assertSee('data-audit-action="device_access.viewed"', false)
            ->assertSee('data-audit-action="diagnosis.started"', false)
            ->assertDontSee('data-audit-action="quote.sent"', false);

        $this->get(route('admin.audit', ['dari' => '2026-11-30', 'sampai' => '2026-12-01']))->assertOk()
            ->assertSee('data-audit-action="diagnosis.started"', false)
            ->assertDontSee('data-audit-action="device_access.viewed"', false);

        $this->get(route('admin.audit', ['dari' => 'kemarin']))->assertSessionHasErrors('dari');

        $this->actingAs(User::factory()->teknisi()->create())->get(route('admin.audit'))->assertForbidden();
    }

    public function test_orphan_consultation_photos_are_pruned(): void
    {
        Storage::fake('local');
        $disk = Storage::disk('local');
        $disk->put('consultations/2026/11/yatim.jpg', 'x');
        $disk->put('consultations/2026/11/dipakai.jpg', 'x');
        $disk->put('consultations/2026/12/baru.jpg', 'x');
        $old = now()->subHours(30)->getTimestamp();
        touch($disk->path('consultations/2026/11/yatim.jpg'), $old);
        touch($disk->path('consultations/2026/11/dipakai.jpg'), $old);

        (new Consultation)->forceFill([
            'branch_id' => $this->admin->branch_id, 'code' => 'KS-NS01-2611-0001', 'name' => 'Budi',
            'whatsapp' => '+6281234567890', 'device_model' => 'iPhone 11', 'complaint' => 'Mati total',
            'photo_disk' => 'local', 'photo_path' => 'consultations/2026/11/dipakai.jpg', 'photo_mime' => 'image/jpeg',
        ])->save();

        $this->artisan('consultations:prune-orphan-photos --dry-run')->assertSuccessful();
        $this->assertTrue($disk->exists('consultations/2026/11/yatim.jpg'));

        $this->artisan('consultations:prune-orphan-photos')->expectsOutput('1 file foto konsultasi yatim dihapus.')->assertSuccessful();
        $this->assertFalse($disk->exists('consultations/2026/11/yatim.jpg'));
        $this->assertTrue($disk->exists('consultations/2026/11/dipakai.jpg'));
        $this->assertTrue($disk->exists('consultations/2026/12/baru.jpg'));
    }
}
