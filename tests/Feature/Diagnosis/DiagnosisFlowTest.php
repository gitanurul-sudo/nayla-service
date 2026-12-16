<?php

namespace Tests\Feature\Diagnosis;

use App\Modules\Diagnosis\Enums\DiagnosisStatus;
use App\Modules\Diagnosis\Models\Diagnosis;
use App\Modules\Diagnosis\Models\DiagnosisVersion;
use App\Modules\Diagnosis\Models\Quote;
use App\Modules\Inventory\Enums\StockMovementType;
use App\Modules\Inventory\Models\SparePart;
use App\Modules\Inventory\Models\SparePartCategory;
use App\Modules\Inventory\Models\StockBalance;
use App\Modules\Inventory\Services\StockMovementService;
use App\Modules\Orders\Enums\ServiceStatus;
use App\Modules\Orders\Models\Order;
use App\Modules\Orders\Services\AssignmentService;
use App\Modules\Orders\Services\OrderPhotoStorage;
use App\Modules\Orders\Services\StatusTransitionService;
use App\Modules\Users\Models\User;
use App\Support\Branches\Branch;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/**
 * Slice 3A — diagnosis bersama + review Admin (G11b, §6.3, §16.7, OD-13, OD-23;
 * keputusan 1a–6a 2 Des 2026).
 */
class DiagnosisFlowTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private User $technician;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake(OrderPhotoStorage::DISK);
        $this->admin = User::factory()->admin()->create(['name' => 'Admin ITC']);
        $this->technician = User::factory()->teknisi()->create(['name' => 'Akun Teknisi NS01']);
        $this->actingAs($this->admin);
    }

    private function inspectingOrder(?User $technician = null): Order
    {
        $order = Order::factory()->create();
        app(AssignmentService::class)->assign($order, $technician ?? $this->technician, $this->admin);
        app(StatusTransitionService::class)->transitionByDiagnosis($order->fresh(), ServiceStatus::DalamPemeriksaan, $this->admin);

        return $order->fresh();
    }

    public function test_starting_diagnosis_moves_queued_order_to_inspection(): void
    {
        $order = Order::factory()->create();
        app(AssignmentService::class)->assign($order, $this->technician, $this->admin);

        $this->actingAs($this->technician);
        $this->get(route('teknisi.diagnosis.show', $order))->assertOk()->assertSee('Pesanan masih antre');
        $this->get(route('teknisi.diagnosis'))->assertOk()->assertSee($order->order_number);

        $this->post(route('teknisi.diagnosis.mulai', $order))->assertSessionHasNoErrors();

        $order->refresh();
        $this->assertSame(ServiceStatus::DalamPemeriksaan, $order->service_status);
        $this->assertSame(DiagnosisStatus::SedangDiagnosis, Diagnosis::query()->where('order_id', $order->id)->value('status'));
        $history = $order->statusHistories()->sole();
        $this->assertSame([ServiceStatus::BaruDicatat, ServiceStatus::DalamPemeriksaan, $this->technician->id],
            [$history->from_status, $history->to_status, $history->changed_by]);
    }

    public function test_admin_start_assigns_branch_technician_when_missing(): void
    {
        $order = Order::factory()->create();
        $this->technician->forceFill(['branch_id' => $order->branch_id])->save();

        $this->post(route('admin.diagnosis.mulai', $order))->assertSessionHasNoErrors();

        $order->refresh();
        $this->assertSame(ServiceStatus::DalamPemeriksaan, $order->service_status);
        $this->assertSame($this->technician->id, (int) $order->activeAssignment->technician_id);
    }

    public function test_start_without_any_technician_account_is_rejected(): void
    {
        $order = Order::factory()->create();
        User::query()->whereKey($this->technician->id)->update(['is_active' => false]);

        $this->post(route('admin.diagnosis.mulai', $order))->assertSessionHasErrors('status');
        $this->assertSame(ServiceStatus::BaruDicatat, $order->fresh()->service_status);
        $this->assertNull(Diagnosis::query()->where('order_id', $order->id)->first());
    }

    /**
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    private function complete(array $overrides = []): array
    {
        return array_merge([
            'findings' => 'LCD retak, baterai drop',
            'recommendation' => 'Ganti LCD dan baterai',
            'estimated_total' => 'Rp 850.000',
            'estimated_duration' => '2 jam',
        ], $overrides);
    }

    private function lock(Order $order): int
    {
        return (int) Diagnosis::query()->where('order_id', $order->id)->value('lock_version');
    }

    private function techPost(string $action, Order $order, array $data = []): TestResponse
    {
        return $this->actingAs($this->technician)->post(route("teknisi.diagnosis.{$action}", $order), $data);
    }

    private function part(string $name, int $stock = 0): SparePart
    {
        $part = SparePart::query()->create([
            'spare_part_category_id' => SparePartCategory::query()->where('name', 'LCD/Layar')->value('id'),
            'name' => $name, 'min_stock' => 0, 'is_active' => true,
        ]);

        if ($stock > 0) {
            app(StockMovementService::class)->record($part, StockMovementType::StokAwal, $stock, null, $this->admin, (string) Str::uuid());
        }

        return $part;
    }

    // ---- 1a: hanya Dalam Pemeriksaan -------------------------------------------

    public function test_diagnosis_requires_order_in_inspection(): void
    {
        $order = Order::factory()->create();
        app(AssignmentService::class)->assign($order, $this->technician, $this->admin);

        // Mengisi/kirim tanpa Mulai Diagnosis tetap ditolak selama pesanan masih antre.
        $this->techPost('draft', $order->fresh(), $this->complete(['lock_version' => 0]))->assertSessionHasErrors('diagnosis');
        $this->techPost('kirim', $order->fresh(), $this->complete(['lock_version' => 0]))->assertSessionHasErrors('diagnosis');
        $this->assertSame(0, Diagnosis::query()->count());
        $this->assertSame(ServiceStatus::BaruDicatat, $order->fresh()->service_status);
    }

    // ---- 2a/4a/6a: alur lengkap ------------------------------------------------------

    public function test_full_flow_draft_submit_revise_resubmit_approve(): void
    {
        $order = $this->inspectingOrder();

        $this->actingAs($this->technician)->get(route('teknisi.diagnosis'))->assertOk()->assertSee($order->order_number);
        $this->techPost('mulai', $order)->assertRedirect(route('teknisi.diagnosis.show', $order));
        $this->assertSame(DiagnosisStatus::SedangDiagnosis, Diagnosis::query()->sole()->status);

        // Draft boleh belum lengkap; ditimpa di versi yang sama (4a).
        $this->techPost('draft', $order, ['findings' => 'LCD retak', 'lock_version' => $this->lock($order)])->assertSessionHasNoErrors();
        $this->techPost('draft', $order, ['findings' => 'LCD retak parah', 'lock_version' => $this->lock($order)])->assertSessionHasNoErrors();
        $this->assertSame(1, DiagnosisVersion::query()->count());
        $this->assertSame(DiagnosisStatus::DraftTersimpan, Diagnosis::query()->sole()->status);

        // Kirim wajib lengkap (6a).
        $this->techPost('kirim', $order, ['findings' => 'LCD retak parah', 'lock_version' => $this->lock($order)])->assertSessionHasErrors('diagnosis');
        $this->techPost('kirim', $order, $this->complete(['lock_version' => $this->lock($order)]))->assertSessionHasNoErrors();

        $diagnosis = Diagnosis::query()->sole();
        $this->assertSame(DiagnosisStatus::MenungguReview, $diagnosis->status);
        $this->assertSame(850000, $diagnosis->latestVersion->estimated_total);
        $this->assertSame(1, $diagnosis->latestVersion->version_number);

        // Teknisi terkunci saat menunggu review.
        $this->techPost('draft', $order, $this->complete(['lock_version' => $this->lock($order)]))->assertSessionHasErrors('diagnosis');

        // Admin melihat di antrean, minta revisi (catatan wajib).
        $this->actingAs($this->admin)->getJson(route('admin.diagnosis.jumlah'))->assertExactJson(['count' => 1]);
        $this->get(route('admin.diagnosis'))->assertOk()->assertSee($order->order_number);
        $this->post(route('admin.diagnosis.revisi', $order), ['lock_version' => $this->lock($order), 'note' => ''])->assertSessionHasErrors('note');
        $this->post(route('admin.diagnosis.revisi', $order), ['lock_version' => $this->lock($order), 'note' => 'Cek konektor cas'])->assertSessionHasNoErrors();

        $this->actingAs($this->technician)->get(route('teknisi.diagnosis.show', $order))->assertSee('Cek konektor cas');
        $this->techPost('kirim', $order, $this->complete(['estimated_total' => '900000', 'lock_version' => $this->lock($order)]))->assertSessionHasNoErrors();

        // Admin mengoreksi → versi 3, lalu setujui.
        $this->actingAs($this->admin)->post(route('admin.diagnosis.koreksi', $order), $this->complete(['estimated_total' => '875000', 'lock_version' => $this->lock($order)]))
            ->assertSessionHasNoErrors();
        $this->post(route('admin.diagnosis.setujui', $order), ['lock_version' => $this->lock($order)])->assertSessionHasNoErrors();

        $diagnosis = Diagnosis::query()->sole();
        $this->assertSame(DiagnosisStatus::Disetujui, $diagnosis->status);
        $this->assertSame($this->admin->id, $diagnosis->approved_by);
        $this->assertSame([1, 2, 3], DiagnosisVersion::query()->whereNotNull('version_number')->orderBy('version_number')->pluck('version_number')->all());
        $this->assertSame(875000, $diagnosis->latestVersion->estimated_total);
        $this->assertSame('admin', $diagnosis->latestVersion->source);

        // Status pesanan tidak berubah oleh diagnosis (D11/D14).
        $this->assertSame(ServiceStatus::DalamPemeriksaan, $order->fresh()->service_status);

        // Buka lagi setelah disetujui (2a): versi lama tetap.
        $this->post(route('admin.diagnosis.revisi', $order), ['lock_version' => $this->lock($order), 'note' => 'Pelanggan minta opsi KW'])->assertSessionHasNoErrors();
        $this->assertSame(DiagnosisStatus::PerluRevisi, Diagnosis::query()->sole()->status);
        $this->assertNull(Diagnosis::query()->sole()->approved_by);
        $this->assertSame(3, DiagnosisVersion::query()->whereNotNull('version_number')->count());
        $this->get(route('admin.diagnosis.show', $order))->assertOk()->assertSee('Versi 3')->assertSee('Rp 875.000');
    }

    // ---- 2a: konflik simpan bersamaan ---------------------------------------------

    public function test_stale_lock_version_is_rejected_not_overwritten(): void
    {
        $order = $this->inspectingOrder();
        $this->techPost('mulai', $order);
        $stale = $this->lock($order);

        $this->actingAs($this->admin)->post(route('admin.diagnosis.draft', $order), ['findings' => 'Versi Admin', 'lock_version' => $stale])->assertSessionHasNoErrors();

        // Teknisi menyimpan dengan versi lama: form biasa → pesan; autosave JSON → 409.
        $this->techPost('draft', $order, ['findings' => 'Versi Teknisi', 'lock_version' => $stale])->assertSessionHasErrors('diagnosis');
        $this->actingAs($this->technician)->postJson(route('teknisi.diagnosis.draft', $order), ['findings' => 'Versi Teknisi', 'lock_version' => $stale])
            ->assertStatus(409);

        $this->assertSame('Versi Admin', DiagnosisVersion::query()->sole()->findings);

        // Autosave dengan versi terbaru → JSON berisi lock_version baru.
        $this->actingAs($this->technician)->postJson(route('teknisi.diagnosis.draft', $order), ['findings' => 'Versi Teknisi', 'lock_version' => $this->lock($order)])
            ->assertOk()->assertJsonPath('lock_version', $this->lock($order));
    }

    // ---- 1c/5a: sparepart katalog + manual, stok 0 boleh, stok tidak dipotong -------

    public function test_part_needs_from_catalog_and_manual_without_touching_stock(): void
    {
        $lcd = $this->part('LCD iPhone 11', 2);
        $battery = $this->part('Baterai iPhone 11');
        $order = $this->inspectingOrder();
        $this->techPost('mulai', $order);

        $html = $this->actingAs($this->technician)->get(route('teknisi.diagnosis.show', $order))->assertOk()->getContent();
        preg_match('/id="part-data"[^>]*>(.*?)<\/script>/s', $html, $m);
        $parts = collect(json_decode($m[1], true))->keyBy('name');
        $this->assertSame('stok 2', $parts['LCD iPhone 11']['meta']);
        $this->assertSame('Habis', $parts['Baterai iPhone 11']['meta']);

        $this->techPost('kirim', $order, $this->complete([
            'lock_version' => $this->lock($order),
            'parts' => [
                ['spare_part_id' => $lcd->id, 'quantity' => 1],
                ['spare_part_id' => $battery->id, 'quantity' => 1],
                ['manual_name' => 'Flexible tombol power', 'quantity' => 2],
                ['spare_part_id' => '', 'manual_name' => '', 'quantity' => 1],
            ],
        ]))->assertSessionHasNoErrors();

        $needs = Diagnosis::query()->sole()->latestVersion->partNeeds()->orderBy('id')->get();
        $this->assertCount(3, $needs);
        $this->assertSame([$lcd->id, $battery->id, null], $needs->pluck('spare_part_id')->all());
        $this->assertSame('Flexible tombol power', $needs[2]->manual_name);
        $this->assertSame(2, StockBalance::query()->where('spare_part_id', $lcd->id)->value('available'));

        $this->actingAs($this->admin)->get(route('admin.diagnosis.show', $order))->assertSee('Flexible tombol power')->assertSee('belum ada di katalog');
    }

    public function test_admin_sees_other_branch_stock_in_part_picker(): void
    {
        $lcd = $this->part('LCD iPhone 11');
        $serpong = Branch::factory()->create(['code' => 'NS02', 'name' => 'Serpong']);
        $serpongAdmin = User::factory()->admin()->forBranch($serpong)->create();
        $this->actingAs($serpongAdmin);
        app(StockMovementService::class)->record($lcd, StockMovementType::StokAwal, 2, null, $serpongAdmin, (string) Str::uuid());

        $this->actingAs($this->admin);
        $order = $this->inspectingOrder();
        $this->post(route('admin.diagnosis.mulai', $order));

        $html = $this->get(route('admin.diagnosis.show', $order))->getContent();
        preg_match('/id="part-data"[^>]*>(.*?)<\/script>/s', $html, $m);
        $this->assertSame('Habis · cabang lain: Serpong 2', collect(json_decode($m[1], true))->firstWhere('id', $lcd->id)['meta']);
        $this->actingAs($this->technician)->get(route('teknisi.diagnosis.show', $order))->assertDontSee('cabang lain: Serpong');
    }

    // ---- 4a: foto diagnosis 0–5 ---------------------------------------------------------

    public function test_diagnosis_photos_max_five_and_kept_out_of_reception(): void
    {
        $order = $this->inspectingOrder();
        $this->techPost('mulai', $order);

        $photos = fn (int $n) => array_map(fn ($i) => UploadedFile::fake()->image("d{$i}.jpg"), range(1, $n));
        $this->techPost('foto', $order, ['photos' => $photos(3)])->assertSessionHasNoErrors();
        $this->actingAs($this->admin)->post(route('admin.diagnosis.foto', $order), ['photos' => $photos(2)])->assertSessionHasNoErrors();
        $this->techPost('foto', $order, ['photos' => $photos(1)])->assertSessionHasErrors('photos');

        $this->assertSame(5, $order->photos()->where('stage', 'diagnosis')->count());
        $this->actingAs($this->admin)->get(route('admin.pesanan.show', $order))->assertSee('FOTO PENERIMAAN (0/');
        $this->get(route('admin.diagnosis.show', $order))->assertSee('FOTO DIAGNOSIS (5/5)');
    }

    // ---- otorisasi -----------------------------------------------------------------

    public function test_only_assigned_technician_and_branch_admin_can_work(): void
    {
        $order = $this->inspectingOrder();
        $otherTech = User::factory()->teknisi()->create();

        $this->actingAs($otherTech)->get(route('teknisi.diagnosis.show', $order))->assertNotFound();
        $this->actingAs($otherTech)->post(route('teknisi.diagnosis.mulai', $order))->assertNotFound();

        // Teknisi tidak punya route setujui/koreksi/revisi.
        $this->actingAs($this->technician)->post(route('admin.diagnosis.setujui', $order), ['lock_version' => 0])->assertForbidden();

        // Admin cabang lain: pesanan tidak terlihat.
        $serpong = Branch::factory()->create(['code' => 'NS02']);
        $this->actingAs(User::factory()->admin()->forBranch($serpong)->create())->get(route('admin.diagnosis.show', $order))->assertNotFound();

        // Penugasan dialihkan → teknisi lama kehilangan akses.
        $this->actingAs($this->admin);
        app(AssignmentService::class)->assign($order, $otherTech, $this->admin, 'Alih tugas');
        $this->actingAs($this->technician)->get(route('teknisi.diagnosis.show', $order))->assertNotFound();

        auth()->logout();
        $this->get(route('admin.diagnosis'))->assertRedirect(route('login'));
        $this->assertSame(0, Diagnosis::query()->count());
    }

    // ---- jalur langsung pelanggan Ditunggu ------------------------------------

    public function test_walk_in_customer_agrees_directly_without_admin_review(): void
    {
        $order = $this->inspectingOrder();
        $order->forceFill(['service_mode' => 'ditunggu'])->save();
        $this->techPost('mulai', $order);

        $this->actingAs($this->technician)->get(route('teknisi.diagnosis.show', $order))->assertOk()->assertSee('data-walkin', false);

        $this->techPost('langsung', $order, $this->complete(['lock_version' => $this->lock($order), 'decision' => 'setuju']))
            ->assertSessionHasNoErrors()->assertRedirect(route('teknisi.pesanan.show', $order));

        $order->refresh();
        $this->assertSame(ServiceStatus::DalamPerbaikan, $order->service_status);
        $this->assertSame(DiagnosisStatus::Disetujui, Diagnosis::query()->where('order_id', $order->id)->sole()->status);
        $quote = Quote::query()->where('order_id', $order->id)->sole();
        $this->assertSame(850000, (int) $quote->total);
        $this->assertSame('setuju', $quote->decision->decision);
        $this->assertDatabaseHas('audit_logs', ['action' => 'diagnosis.walk_in_decided', 'subject_id' => $order->id]);
    }

    public function test_walk_in_rejection_needs_reason_and_cancels_order(): void
    {
        $order = $this->inspectingOrder();
        $order->forceFill(['service_mode' => 'ditunggu'])->save();
        $this->techPost('mulai', $order);

        $this->techPost('langsung', $order, $this->complete(['lock_version' => $this->lock($order), 'decision' => 'tolak']))
            ->assertSessionHasErrors('reason');
        $this->assertSame(ServiceStatus::DalamPemeriksaan, $order->fresh()->service_status);

        $this->techPost('langsung', $order, $this->complete(['lock_version' => $this->lock($order), 'decision' => 'tolak', 'reason' => 'Kemahalan']))
            ->assertSessionHasNoErrors();
        $this->assertSame(ServiceStatus::Dibatalkan, $order->fresh()->service_status);
    }

    public function test_walk_in_shortcut_is_only_for_waiting_orders(): void
    {
        $order = $this->inspectingOrder();
        $order->forceFill(['service_mode' => 'ditinggal'])->save();
        $this->techPost('mulai', $order);

        $this->actingAs($this->technician)->get(route('teknisi.diagnosis.show', $order))->assertOk()->assertDontSee('data-walkin', false);
        $this->techPost('langsung', $order, $this->complete(['lock_version' => $this->lock($order), 'decision' => 'setuju']))
            ->assertSessionHasErrors('decision');
        $this->assertSame(ServiceStatus::DalamPemeriksaan, $order->fresh()->service_status);
    }

    public function test_review_count_is_branch_scoped(): void
    {
        $order = $this->inspectingOrder();
        $this->techPost('mulai', $order);
        $this->techPost('kirim', $order, $this->complete(['lock_version' => $this->lock($order)]));

        $serpong = Branch::factory()->create(['code' => 'NS02']);
        $this->actingAs(User::factory()->admin()->forBranch($serpong)->create())
            ->getJson(route('admin.diagnosis.jumlah'))->assertExactJson(['count' => 0]);
        $this->actingAs($this->admin)->getJson(route('admin.diagnosis.jumlah'))
            ->assertExactJson(['count' => 1])->assertHeader('Cache-Control', 'no-store, private');
    }
}
