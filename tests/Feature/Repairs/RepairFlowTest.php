<?php

namespace Tests\Feature\Repairs;

use App\Modules\Diagnosis\Enums\QuoteStatus;
use App\Modules\Diagnosis\Models\Quote;
use App\Modules\Diagnosis\Services\DiagnosisWorkflow;
use App\Modules\Diagnosis\Services\QuoteWorkflow;
use App\Modules\Inventory\Enums\StockMovementType;
use App\Modules\Inventory\Models\SparePart;
use App\Modules\Inventory\Models\SparePartCategory;
use App\Modules\Inventory\Models\StockBalance;
use App\Modules\Inventory\Models\StockMovement;
use App\Modules\Orders\Enums\ServiceStatus;
use App\Modules\Orders\Models\Order;
use App\Modules\Orders\Services\AssignmentService;
use App\Modules\Orders\Services\StatusTransitionService;
use App\Modules\Purchases\Models\Purchase;
use App\Modules\Repairs\Models\PartUsage;
use App\Modules\Repairs\Models\RepairLog;
use App\Modules\Users\Models\User;
use App\Support\Branches\Branch;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use LogicException;
use Tests\TestCase;

/**
 * Slice 5B — pemakaian sparepart, pengembalian, Perbaikan Selesai → Siap Diambil, kerusakan
 * tambahan → penawaran revisi, pembelian untuk nota (§14.4.4/§14.4.5/§16.6/§16.9; OD-29;
 * AT-13, AT-28..30, AT-32; keputusan 4a 5a 6a + 1a 2a 3a 4a, 2 Des 2026).
 */
class RepairFlowTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private User $technician;

    private SparePart $lcd;

    protected function setUp(): void
    {
        parent::setUp();

        $this->admin = User::factory()->admin()->create(['name' => 'Admin ITC']);
        $this->technician = User::factory()->teknisi()->create(['name' => 'Akun Teknisi']);
        $this->actingAs($this->admin);

        $this->lcd = SparePart::query()->create([
            'spare_part_category_id' => SparePartCategory::query()->where('name', 'LCD/Layar')->value('id'),
            'name' => 'LCD iPhone 11', 'min_stock' => 1, 'is_active' => true,
        ]);
        $this->post(route('admin.pembelian.store'), [
            'purchased_on' => now('Asia/Jakarta')->toDateString(),
            'items' => [['spare_part_id' => $this->lcd->id, 'quantity' => 3, 'unit_cost' => '450.000']],
            'submission_token' => (string) Str::uuid(),
        ])->assertSessionHasNoErrors();
    }

    /** Pesanan Dalam Perbaikan: diagnosis disetujui (butuh LCD), penawaran v1 850.000 disetujui. */
    private function orderInRepair(): Order
    {
        $order = Order::factory()->create(['order_number' => 'NS01-2612-'.random_int(1000, 9999)]);
        app(AssignmentService::class)->assign($order, $this->technician, $this->admin);
        $order = app(StatusTransitionService::class)->transitionByDiagnosis($order->fresh(), ServiceStatus::DalamPemeriksaan, $this->admin);

        $workflow = app(DiagnosisWorkflow::class);
        $d = $workflow->start($order, $this->technician);
        $d = $workflow->submit($order, [
            'findings' => 'LCD retak', 'recommendation' => 'Ganti LCD', 'estimated_total' => 850000, 'estimated_duration' => '2 jam',
            'parts' => [['spare_part_id' => $this->lcd->id, 'quantity' => 1]],
        ], $d->lock_version, $this->technician);
        $workflow->approve($order, $d->lock_version, $this->admin);

        $quotes = app(QuoteWorkflow::class);
        $quote = $quotes->send($order->fresh(), 850000, '2 jam', null, (string) Str::uuid(), $this->admin);
        $quotes->decide($order->fresh(), $quote, 'setuju', null, $this->admin);

        return $order->fresh();
    }

    /** @param list<array{0: int, 1: int}> $rows */
    private function useParts(Order $order, array $rows, ?string $token = null, bool $asTechnician = true): TestResponse
    {
        $route = $asTechnician ? route('teknisi.pesanan.pemakaian', $order) : route('admin.pesanan.pemakaian', $order);
        if ($asTechnician) {
            $this->actingAs($this->technician);
        }

        return $this->post($route, [
            'items' => array_map(fn (array $row) => ['spare_part_id' => $row[0], 'quantity' => $row[1]], $rows),
            'batch_token' => $token ?? (string) Str::uuid(),
        ]);
    }

    private function stock(): StockBalance
    {
        // Saldo cabang ITC apa pun akun yang sedang login (lewati scope cabang hanya di tes).
        return StockBalance::query()->withoutGlobalScopes()
            ->where('branch_id', $this->admin->branch_id)->where('spare_part_id', $this->lcd->id)->firstOrFail();
    }

    public function test_usage_reduces_stock_once_in_steps_with_cost_snapshot(): void
    {
        $order = $this->orderInRepair();
        // AT-13: diagnosis yang membutuhkan LCD tidak mengurangi stok.
        $this->assertSame(3, $this->stock()->available);

        $page = $this->actingAs($this->technician)->get(route('teknisi.pesanan.show', $order))->assertOk()
            ->assertSee('Simpan sparepart')->assertSee('"name":"LCD iPhone 11","stock":3,"needed":true', false);
        $this->assertStringNotContainsString('450.000', $page->getContent(), 'Teknisi tidak melihat harga modal (AT-31).');

        $token = (string) Str::uuid();
        $this->useParts($order, [[$this->lcd->id, 1]], $token)->assertSessionHasNoErrors()->assertRedirect();
        $this->useParts($order, [[$this->lcd->id, 1]], $token); // klik ganda
        $this->assertSame(2, $this->stock()->available);

        // Bertahap: batch kedua (AT-28).
        $this->useParts($order, [[$this->lcd->id, 1]])->assertSessionHasNoErrors();
        $this->assertSame(1, $this->stock()->available);
        $this->assertSame(2, PartUsage::query()->where('order_id', $order->id)->count());
        $this->assertSame([450000], PartUsage::query()->pluck('unit_cost')->unique()->values()->all());
        $this->assertSame('Nota '.$order->order_number, StockMovement::query()->where('type', StockMovementType::Pemakaian)->value('reason'));

        $this->actingAs($this->admin)->get(route('admin.pesanan.show', $order))->assertOk()
            ->assertSee('PERBAIKAN &amp; SPAREPART', false)->assertSee('Rp 450.000');
    }

    public function test_usage_is_rejected_when_stock_short_or_not_repairing_or_not_assigned(): void
    {
        $order = $this->orderInRepair();

        // AT-30: tidak bisa minus.
        $this->useParts($order, [[$this->lcd->id, 4]])->assertSessionHasErrors('items');
        $this->assertSame(3, $this->stock()->available);
        $this->assertSame(0, PartUsage::query()->count());

        // FR-TEK-ANT-10: belum Dalam Perbaikan → ditolak.
        $waiting = Order::factory()->create();
        app(AssignmentService::class)->assign($waiting, $this->technician, $this->admin);
        $this->useParts($waiting, [[$this->lcd->id, 1]])->assertSessionHasErrors('items');

        // Teknisi lain / admin cabang lain → 404.
        $this->actingAs(User::factory()->teknisi()->create())
            ->post(route('teknisi.pesanan.pemakaian', $order), ['items' => [['spare_part_id' => $this->lcd->id, 'quantity' => 1]], 'batch_token' => (string) Str::uuid()])
            ->assertNotFound();
        $serpong = Branch::factory()->create(['code' => 'NS02']);
        $this->actingAs(User::factory()->admin()->forBranch($serpong)->create())
            ->post(route('admin.pesanan.pemakaian', $order), ['items' => [['spare_part_id' => $this->lcd->id, 'quantity' => 1]], 'batch_token' => (string) Str::uuid()])
            ->assertNotFound();
        $this->assertSame(3, $this->stock()->available);
    }

    public function test_admin_returns_part_referencing_original_usage(): void
    {
        $order = $this->orderInRepair();
        $this->useParts($order, [[$this->lcd->id, 2]]);
        $usage = PartUsage::query()->sole();
        $return = fn (int $qty, int $damaged, ?string $reason = 'Salah tipe') => $this->post(route('admin.pesanan.pemakaian.kembali', [$order, $usage]), array_filter([
            'quantity' => $qty, 'to_damaged' => $damaged, 'reason' => $reason, 'submission_token' => (string) Str::uuid(),
        ], fn ($v) => $v !== null));

        // Teknisi tidak boleh mencatat pengembalian (4a).
        $this->actingAs($this->technician);
        $return(1, 0)->assertForbidden();

        $this->actingAs($this->admin);
        $return(1, 0, null)->assertSessionHasErrors('reason');
        $return(1, 0)->assertSessionHasNoErrors();
        $return(1, 1, 'Retak saat dipasang')->assertSessionHasNoErrors();
        $return(1, 0)->assertSessionHasErrors('quantity');

        $this->assertSame(2, $this->stock()->available); // 3 - 2 + 1
        $this->assertSame(1, $this->stock()->damaged);
        $this->assertSame(2, $usage->fresh()->returned_quantity);
        $usageMovement = (int) $usage->stock_movement_id;
        $this->assertSame(2, StockMovement::query()->where('reference_movement_id', $usageMovement)->count(), 'Koreksi = transaksi baru merujuk awal (AT-32).');

        $this->expectException(LogicException::class);
        $usage->fresh()->delete();
    }

    public function test_usage_form_lists_only_stocked_parts_with_search_and_repair_section_first(): void
    {
        // CR-UJI-17: barang tanpa stok di cabang ini tidak ikut di pilihan (katalog bisa 2.000+ barang).
        $noStock = SparePart::query()->create([
            'spare_part_category_id' => $this->lcd->spare_part_category_id, 'name' => 'LCD Tanpa Stok', 'min_stock' => 0, 'is_active' => true,
        ]);
        $order = $this->orderInRepair();

        $html = $this->actingAs($this->technician)->get(route('teknisi.pesanan.show', $order))->assertOk()
            ->assertSee('data-usage-input', false)
            ->assertSee('"name":"LCD iPhone 11","stock":3,"needed":true', false)
            ->assertSee('Sudah selesai diperbaiki?')
            ->assertSee('Ketemu kerusakan lain?')
            ->assertDontSee('LCD Tanpa Stok')
            ->getContent();
        // Saat Dalam Perbaikan, panel Perbaikan di atas data perangkat.
        $this->assertLessThan(strpos($html, 'HP &amp; KELUHAN'), strpos($html, 'id="perbaikan"'));
        $this->assertNotNull($noStock->id);
    }

    public function test_technician_completion_goes_straight_to_ready_for_pickup(): void
    {
        $order = $this->orderInRepair();

        // Siap Diambil manual sebelum teknisi selesai → ditolak.
        $this->post(route('admin.pesanan.siap-diambil', $order))->assertSessionHasErrors('repair');

        $this->actingAs($this->technician)->post(route('teknisi.pesanan.selesai', $order), ['note' => 'LCD diganti'])
            ->assertSessionHasNoErrors()
            ->assertRedirect(route('teknisi.antrean'));

        $order->refresh();
        $this->assertSame(ServiceStatus::SiapDiambil, $order->service_status);
        $this->assertNull($order->activeAssignment);
        $this->assertSame(AssignmentService::END_REPAIR_DONE, $order->assignments()->latest('id')->value('end_reason'));
        $this->assertSame([RepairLog::SELESAI, RepairLog::SIAP_DIAMBIL], RepairLog::query()->orderBy('id')->pluck('type')->all());
        $this->assertSame($this->technician->id, (int) $order->statusHistories()->latest('id')->value('changed_by'));

        // Penugasan berakhir: teknisi kehilangan akses aksi & data sensitif (G1b).
        // Pesan sukses tampil (CR-UJI-17), tapi pesanan sudah keluar dari tabel antrean.
        $this->get(route('teknisi.antrean'))->assertSee('selesai. Status: Siap Diambil.')
            ->assertDontSee('data-row-link="'.route('teknisi.pesanan.show', $order).'"', false);
        $this->get(route('teknisi.antrean'))->assertDontSee($order->order_number);
        $this->post(route('teknisi.pesanan.pemakaian', $order), ['items' => [['spare_part_id' => $this->lcd->id, 'quantity' => 1]], 'batch_token' => (string) Str::uuid()])->assertNotFound();
        $this->get(route('teknisi.dashboard'))->assertSee('data-count="finished">1<', false);

        $this->actingAs($this->admin)->get(route('admin.pesanan'))->assertDontSee('menunggu cek Admin');
    }

    public function test_extra_damage_revision_rejected_continues_with_original_quote(): void
    {
        $order = $this->orderInRepair();

        $this->actingAs($this->technician)->post(route('teknisi.pesanan.kerusakan', $order), ['note' => 'Konektor cas longgar'])->assertSessionHasNoErrors();

        $this->actingAs($this->admin)->get(route('admin.pesanan'))->assertSee('1 laporan kerusakan tambahan');
        $this->get(route('admin.diagnosis.show', $order))->assertOk()
            ->assertSee('Teknisi melaporkan kerusakan tambahan')->assertSee('KIRIM PENAWARAN REVISI')->assertSee('value="Konektor cas longgar"', false);

        $send = fn (?string $note) => $this->post(route('admin.penawaran.kirim', $order), [
            'total' => '1.100.000', 'duration' => '3 jam', 'note' => $note, 'submission_token' => (string) Str::uuid(),
        ]);
        $send('')->assertSessionHasErrors('note');
        $send('Ganti konektor cas +250.000');
        $this->assertSame(ServiceStatus::MenungguPersetujuan, $order->fresh()->service_status);
        $this->get(route('admin.perbaikan'))->assertDontSee('data-extra-damage-order', false);

        // 1a: perbaikan berhenti sementara.
        $this->useParts($order, [[$this->lcd->id, 1]])->assertSessionHasErrors('items');

        // 2a: tolak tambahan → lanjut sesuai versi 1.
        $revision = Quote::query()->where('order_id', $order->id)->where('version_number', 2)->sole();
        $this->actingAs($this->admin)->post(route('admin.penawaran.keputusan', [$order, $revision]), ['decision' => 'tolak', 'note' => 'Nanti saja'])->assertSessionHasNoErrors();
        $this->assertSame(ServiceStatus::DalamPerbaikan, $order->fresh()->service_status);
        $this->assertSame(QuoteStatus::Disetujui, Quote::query()->where('order_id', $order->id)->where('version_number', 1)->value('status'));
        $this->assertStringContainsString('Lanjut sesuai penawaran versi 1', $order->statusHistories()->latest('id')->value('note'));

        // Pelanggan tetap melihat total yang berlaku (versi 1).
        auth()->logout();
        $wa4 = substr(preg_replace('/\D+/', '', $order->customer->phone), -4);
        $this->post(route('customer.status.cek'), ['nomor_nota' => $order->order_number, 'wa4' => $wa4]);
        $this->get(route('customer.status.hasil'))->assertSee('data-quote-total>Rp 850.000<', false);
    }

    public function test_approved_revision_replaces_quote_and_resets_old_done_flag(): void
    {
        $order = $this->orderInRepair();
        // Pesanan lama yang sudah ditandai selesai tapi belum Siap Diambil (sebelum alur otomatis).
        $this->travel(1)->minutes();
        \App\Modules\Repairs\Models\Repair::query()->forceCreate(['order_id' => $order->id, 'technical_done_at' => now(), 'technical_done_by' => $this->technician->id]);
        $this->actingAs($this->technician)->post(route('teknisi.pesanan.kerusakan', $order), ['note' => 'x'])->assertSessionHasErrors('note');

        $this->travel(1)->minutes();
        $this->actingAs($this->admin)->post(route('admin.penawaran.kirim', $order), [
            'total' => '1.100.000', 'duration' => '3 jam', 'note' => 'Tambah ganti baterai', 'submission_token' => (string) Str::uuid(),
        ])->assertSessionHasNoErrors();
        $this->travel(1)->minutes();
        $revision = Quote::query()->where('order_id', $order->id)->where('version_number', 2)->sole();
        $this->post(route('admin.penawaran.keputusan', [$order, $revision]), ['decision' => 'setuju'])->assertSessionHasNoErrors();

        $this->assertSame(ServiceStatus::DalamPerbaikan, $order->fresh()->service_status);
        $this->assertSame(QuoteStatus::Diganti, Quote::query()->where('order_id', $order->id)->where('version_number', 1)->value('status'));

        // Tanda selesai lama tidak berlaku untuk putaran perbaikan baru.
        $this->get(route('admin.perbaikan'))->assertDontSee('data-awaiting-order', false);
        $this->post(route('admin.pesanan.siap-diambil', $order))->assertSessionHasErrors('repair');
    }

    public function test_purchase_can_be_linked_to_an_order_number(): void
    {
        $order = $this->orderInRepair();
        $buy = fn (string $number) => $this->post(route('admin.pembelian.store'), [
            'order_number' => $number,
            'purchased_on' => now('Asia/Jakarta')->toDateString(),
            'items' => [['spare_part_id' => $this->lcd->id, 'quantity' => 1, 'unit_cost' => '470.000']],
            'submission_token' => (string) Str::uuid(),
        ]);

        $buy('NS01-2612-0000')->assertSessionHasErrors('order_number');
        $buy(strtolower($order->order_number))->assertSessionHasNoErrors();

        $purchase = Purchase::query()->whereNotNull('order_id')->sole();
        $this->assertSame($order->id, $purchase->order_id);
        $this->get(route('admin.pembelian.show', $purchase))->assertSee('data-purchase-order', false);
        $this->get(route('admin.pesanan.show', $order))->assertSee('SPAREPART DIBELI KHUSUS UNTUK NOTA INI')->assertSee('data-order-purchase-total>Rp 470.000<', false);
        $this->get(route('admin.pembelian.create', ['nota' => $order->order_number]))->assertSee('value="'.$order->order_number.'"', false);

        // Nota cabang lain tidak bisa ditautkan.
        $serpong = Branch::factory()->create(['code' => 'NS02']);
        $this->actingAs(User::factory()->admin()->forBranch($serpong)->create());
        $buy($order->order_number)->assertSessionHasErrors('order_number');
        $this->assertSame(1, DB::table('purchases')->whereNotNull('order_id')->count());
    }
}
