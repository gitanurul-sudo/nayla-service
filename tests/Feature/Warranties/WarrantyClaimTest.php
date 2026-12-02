<?php

namespace Tests\Feature\Warranties;

use App\Modules\Diagnosis\Services\DiagnosisWorkflow;
use App\Modules\Diagnosis\Services\QuoteWorkflow;
use App\Modules\Inventory\Models\SparePart;
use App\Modules\Inventory\Models\SparePartCategory;
use App\Modules\Orders\Enums\ServiceStatus;
use App\Modules\Orders\Models\Order;
use App\Modules\Orders\Services\AssignmentService;
use App\Modules\Orders\Services\OrderIntakeService;
use App\Modules\Orders\Services\StatusTransitionService;
use App\Modules\Payments\Queries\Billing;
use App\Modules\Repairs\Models\PartUsage;
use App\Modules\Repairs\Services\RepairWorkflow;
use App\Modules\Users\Models\User;
use App\Modules\Warranties\Models\WarrantyClaim;
use App\Modules\Warranties\Models\WarrantyItem;
use App\Support\Audit\AuditLog;
use App\Support\Branches\Branch;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/**
 * Slice 7B — garansi per item & klaim (§14.3.1–§14.3.5, §16.11; AT-25; OD-09, OD-18;
 * keputusan 3a 4a 5a, 2 Des 2026).
 */
class WarrantyClaimTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private User $technician;

    private SparePart $lcd;

    private int $seq = 0;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake(OrderIntakeService::PHOTO_DISK);

        $this->admin = User::factory()->admin()->create();
        $this->technician = User::factory()->teknisi()->create();
        $this->actingAs($this->admin);

        $this->lcd = SparePart::query()->create([
            'spare_part_category_id' => SparePartCategory::query()->where('name', 'LCD/Layar')->value('id'),
            'name' => 'LCD iPhone 11', 'min_stock' => 1, 'is_active' => true,
        ]);
        $this->post(route('admin.pembelian.store'), [
            'purchased_on' => now('Asia/Jakarta')->toDateString(),
            'items' => [['spare_part_id' => $this->lcd->id, 'quantity' => 5, 'unit_cost' => '450000']],
            'submission_token' => (string) Str::uuid(),
        ])->assertSessionHasNoErrors();
    }

    /** Bawa pesanan dari Dalam Pemeriksaan sampai diagnosis (butuh LCD) disetujui. */
    private function examine(Order $order): Order
    {
        app(AssignmentService::class)->assign($order, $this->technician, $this->admin);
        $order = app(StatusTransitionService::class)->transition($order->fresh(), ServiceStatus::DalamPemeriksaan, $this->admin);
        $workflow = app(DiagnosisWorkflow::class);
        $d = $workflow->start($order, $this->technician);
        $d = $workflow->submit($order, [
            'findings' => 'LCD bergaris', 'recommendation' => 'Ganti LCD', 'estimated_total' => 850000, 'estimated_duration' => '2 jam',
            'parts' => [['spare_part_id' => $this->lcd->id, 'quantity' => 1]],
        ], $d->lock_version, $this->technician);
        $workflow->approve($order, $d->lock_version, $this->admin);

        return $order->fresh();
    }

    /** Pakai 1 LCD, selesai, siap diambil. */
    private function repairAndReady(Order $order): Order
    {
        $this->post(route('admin.pesanan.pemakaian', $order), [
            'items' => [['spare_part_id' => $this->lcd->id, 'quantity' => 1]], 'batch_token' => (string) Str::uuid(),
        ])->assertSessionHasNoErrors();
        app(RepairWorkflow::class)->complete($order->fresh(), null, $this->technician);
        app(RepairWorkflow::class)->markReady($order->fresh(), $this->admin);

        return $order->fresh();
    }

    private function handOver(Order $order, array $warranty = []): TestResponse
    {
        return $this->post(route('admin.pesanan.serah-terima', $order), [
            'receiver_name' => 'Bu Sari',
            'handed_at' => now('Asia/Jakarta')->format('Y-m-d\TH:i'),
            'warranty' => $warranty,
        ]);
    }

    /** Pesanan berbayar biasa sampai Selesai dengan garansi LCD 30 hari, tanpa garansi jasa. */
    private function completedOrder(): Order
    {
        $order = $this->examine(Order::factory()->create(['order_number' => sprintf('NS01-2611-%04d', ++$this->seq)]));
        $quotes = app(QuoteWorkflow::class);
        $quote = $quotes->send($order, 850000, '2 jam', null, (string) Str::uuid(), $this->admin);
        $quotes->decide($order->fresh(), $quote, 'setuju', null, $this->admin);
        $order = $this->repairAndReady($order->fresh());

        $this->post(route('admin.pesanan.pembayaran', $order), [
            'amount' => '850000', 'method' => 'tunai', 'paid_at' => now('Asia/Jakarta')->format('Y-m-d\TH:i'), 'submission_token' => (string) Str::uuid(),
        ])->assertSessionHasNoErrors();

        // Default kategori LCD = 7 hari & jasa = 7 hari ditampilkan; Admin pilih LCD 30, jasa tanpa.
        $this->get(route('admin.pesanan.show', $order))->assertSee('data-warranty-fields', false)
            ->assertSee('<option value="7" selected>7 hari</option>', false);
        $this->handOver($order, ['part_'.$this->lcd->id => '30', 'jasa' => '0'])->assertSessionHasNoErrors();

        return $order->fresh();
    }

    private function claim(Order $source, array $items, ?string $reason = null): TestResponse
    {
        return $this->post(route('admin.pesanan.store'), [
            'submission_token' => (string) Str::uuid(),
            'customer_id' => $source->customer_id,
            'warranty_of_order_id' => $source->id,
            'warranty_claim' => array_filter(['items' => $items, 'exception_reason' => $reason]),
            'device_brand' => $source->device_brand,
            'device_model' => $source->device_model,
            'initial_need' => 'Klaim garansi LCD',
            'complaint' => 'LCD bergaris lagi',
            'accessories' => 'Tidak ada',
            'physical_condition' => 'Mulus',
            'device_access_method' => 'tidak_perlu',
            'photos' => [UploadedFile::fake()->image('depan.jpg')],
        ]);
    }

    public function test_handover_stores_warranty_per_item_and_valid_claim_is_free_but_costs_recorded(): void
    {
        $source = $this->completedOrder();
        $item = WarrantyItem::query()->sole();
        $this->assertSame([30, 1], [$item->days, $item->quantity]);
        $this->assertSame(now('Asia/Jakarta')->addDays(30)->toDateString(), $item->ends_on->toDateString());

        // Default kategori berubah → garansi tersimpan tidak berubah.
        $category = SparePartCategory::query()->where('name', 'LCD/Layar')->firstOrFail();
        $this->patch(route('admin.master-sparepart.kategori.garansi', $category), ['warranty_days' => 14])->assertSessionHasNoErrors();
        $this->patch(route('admin.master-sparepart.kategori.garansi', $category), ['warranty_days' => 5])->assertSessionHasErrors('warranty_days');
        $this->assertSame(14, $category->fresh()->warranty_days);
        $this->assertSame(30, $item->fresh()->days);

        $this->get(route('admin.pesanan.show', $source))->assertSee('data-warranty-item', false)->assertSee('data-claim-form', false);
        $this->get(route('admin.pesanan.create', ['wa' => $source->customer->phone, 'customer' => $source->customer_id, 'garansi' => $source->id, 'item' => [$item->id]]))
            ->assertOk()->assertSee('KLAIM GARANSI · NOTA ASAL '.$source->order_number)->assertSee('Klaim ke-1')
            ->assertSee('value="'.$source->device_brand.'"', false);

        $this->claim($source, [$item->id])->assertSessionHasNoErrors();
        $claimOrder = Order::query()->whereNotNull('warranty_of_order_id')->sole();
        $this->assertSame($source->id, $claimOrder->warranty_of_order_id);
        $this->assertSame(1, WarrantyClaim::query()->sole()->claim_number);
        $this->assertTrue(AuditLog::query()->where('action', 'warranty.claimed')->exists());

        // Keputusan valid hanya setelah diagnosis disetujui.
        $this->post(route('admin.pesanan.klaim-garansi', $claimOrder), ['decision' => 'valid'])->assertSessionHasErrors('decision');
        $claimOrder = $this->examine($claimOrder);
        $this->post(route('admin.pesanan.klaim-garansi', $claimOrder), ['decision' => 'valid'])->assertSessionHasNoErrors();
        $claimOrder->refresh();
        $this->assertSame(ServiceStatus::DalamPerbaikan, $claimOrder->service_status);
        $this->assertSame(0, app(Billing::class)->total($claimOrder));

        // AT-25: gratis bagi pelanggan, tapi stok & modal tetap tercatat; serah terima tanpa bayar.
        $claimOrder = $this->repairAndReady($claimOrder);
        $this->assertSame(450000, PartUsage::query()->where('order_id', $claimOrder->id)->sole()->unit_cost);
        $this->get(route('admin.pesanan.show', $claimOrder))->assertSee('data-claim-badge', false)
            ->assertSee('Klaim ke-1')->assertDontSee('data-warranty-fields', false);
        $this->handOver($claimOrder)->assertSessionHasNoErrors();
        $this->assertSame(ServiceStatus::Selesai, $claimOrder->fresh()->service_status);
        $this->assertSame(1, WarrantyItem::query()->count(), 'Klaim tidak membuat/memperpanjang garansi.');
        $this->get(route('admin.pesanan.show', $source))->assertSee('Ke-1 ('.$claimOrder->order_number, false);
    }

    public function test_second_claim_needs_exception_reason_and_invalid_claim_is_not_counted(): void
    {
        $source = $this->completedOrder();
        $item = WarrantyItem::query()->sole();

        $this->claim($source, [$item->id])->assertSessionHasNoErrors();
        $first = Order::query()->whereNotNull('warranty_of_order_id')->sole();

        // Klaim ke-2 (klaim pertama masih menunggu) wajib alasan pengecualian.
        $this->claim($source, [$item->id])->assertSessionHasErrors('warranty_claim.exception_reason');
        $this->assertSame(1, Order::query()->whereNotNull('warranty_of_order_id')->count(), 'Gagal → pesanan klaim tidak tersimpan.');

        $this->claim($source, [$item->id], 'Kualitas LCD dari toko, bukan kesalahan pemakai')->assertSessionHasNoErrors();
        $second = WarrantyClaim::query()->latest('id')->first();
        $this->assertSame(2, $second->claim_number);
        $this->assertSame('Kualitas LCD dari toko, bukan kesalahan pemakai', $second->exception_reason);

        // Tidak valid: alasan wajib; lanjut penawaran berbayar biasa.
        $this->post(route('admin.pesanan.klaim-garansi', $first), ['decision' => 'tidak_valid'])->assertSessionHasErrors('decision_note');
        $this->post(route('admin.pesanan.klaim-garansi', $first), ['decision' => 'tidak_valid', 'decision_note' => 'Bekas jatuh'])->assertSessionHasNoErrors();
        $this->post(route('admin.pesanan.klaim-garansi', $first), ['decision' => 'valid'])->assertSessionHasErrors('decision');
        $first = $this->examine($first->fresh());
        app(QuoteWorkflow::class)->send($first, 300000, '1 jam', null, (string) Str::uuid(), $this->admin);
        $this->assertSame(ServiceStatus::MenungguPersetujuan, $first->fresh()->service_status);
        $this->assertTrue(AuditLog::query()->where('action', 'warranty.claim_invalid')->exists());
    }

    public function test_expired_or_foreign_items_cannot_be_claimed(): void
    {
        $source = $this->completedOrder();
        $item = WarrantyItem::query()->sole();

        $other = $this->completedOrder();
        $otherItem = WarrantyItem::query()->where('order_id', $other->id)->sole();
        $this->claim($source, [$otherItem->id])->assertSessionHasErrors('warranty_claim.items');
        $this->claim($source, [])->assertSessionHasErrors('warranty_claim.items');

        $this->travel(31)->days();
        $this->claim($source, [$item->id])->assertSessionHasErrors('warranty_claim.items');
        $this->assertSame(0, WarrantyClaim::query()->count());
    }

    public function test_claim_decision_is_admin_of_branch_only(): void
    {
        $source = $this->completedOrder();
        $this->claim($source, [WarrantyItem::query()->sole()->id])->assertSessionHasNoErrors();
        $claimOrder = Order::query()->whereNotNull('warranty_of_order_id')->sole();

        $this->actingAs($this->technician);
        $this->post(route('admin.pesanan.klaim-garansi', $claimOrder), ['decision' => 'tidak_valid', 'decision_note' => 'x'])->assertForbidden();

        $serpong = Branch::factory()->create(['code' => 'NS02']);
        $this->actingAs(User::factory()->admin()->forBranch($serpong)->create());
        $this->post(route('admin.pesanan.klaim-garansi', $claimOrder), ['decision' => 'tidak_valid', 'decision_note' => 'x'])->assertNotFound();
    }
}
