<?php

namespace Tests\Feature\Purchases;

use App\Modules\Inventory\Enums\StockMovementType;
use App\Modules\Inventory\Models\SparePart;
use App\Modules\Inventory\Models\SparePartCategory;
use App\Modules\Inventory\Models\StockBalance;
use App\Modules\Inventory\Models\StockMovement;
use App\Modules\Purchases\Models\Purchase;
use App\Modules\Purchases\Models\Supplier;
use App\Modules\Users\Models\User;
use App\Support\Branches\Branch;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use LogicException;
use Tests\TestCase;

/**
 * Slice 5A — supplier global (OD-16), pembelian (§14.4.3 DEC-28; AT-27, AT-31, AT-36),
 * stok rusak (OD-17). Keputusan 2 Des 2026: 1a 2b 3a.
 */
class PurchaseFlowTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        $this->admin = User::factory()->admin()->create();
        $this->actingAs($this->admin);
    }

    private function part(string $name = 'LCD iPhone 11'): SparePart
    {
        return SparePart::query()->create([
            'spare_part_category_id' => SparePartCategory::query()->where('name', 'LCD/Layar')->value('id'),
            'name' => $name,
            'min_stock' => 1,
            'is_active' => true,
        ]);
    }

    /** @param list<array<string, mixed>> $items */
    private function buy(array $items, array $extra = [], ?string $token = null): TestResponse
    {
        return $this->post(route('admin.pembelian.store'), $extra + [
            'purchased_on' => now('Asia/Jakarta')->toDateString(),
            'items' => $items,
            'submission_token' => $token ?? (string) Str::uuid(),
        ]);
    }

    private function balance(SparePart $part): StockBalance
    {
        return StockBalance::query()->where('spare_part_id', $part->id)->firstOrFail();
    }

    public function test_purchase_adds_stock_updates_cost_and_keeps_old_snapshot(): void
    {
        $lcd = $this->part();
        $battery = $this->part('Baterai iPhone 11');
        $supplier = Supplier::query()->create(['name' => 'Toko Part Jaya']);

        $this->buy([
            ['spare_part_id' => $lcd->id, 'quantity' => 3, 'unit_cost' => 'Rp 450.000'],
            ['spare_part_id' => '', 'quantity' => '', 'unit_cost' => ''], // baris kosong diabaikan
            ['spare_part_id' => $battery->id, 'quantity' => 2, 'unit_cost' => '150000'],
        ], ['supplier_id' => $supplier->id, 'supplier_invoice' => 'INV-77'])->assertSessionHasNoErrors()->assertRedirect();

        $purchase = Purchase::query()->sole();
        $this->assertSame(3 * 450000 + 2 * 150000, $purchase->total);
        $this->assertSame(2, $purchase->items()->count());
        $this->assertSame(3, $this->balance($lcd)->available);
        $this->assertSame(450000, $this->balance($lcd)->last_cost);

        // Pembelian kedua beda harga: harga modal terkini berubah, snapshot lama tetap (AT-27).
        $this->buy([['spare_part_id' => $lcd->id, 'quantity' => 1, 'unit_cost' => '480000']])->assertSessionHasNoErrors();
        $this->assertSame(4, $this->balance($lcd)->available);
        $this->assertSame(480000, $this->balance($lcd)->last_cost);
        $this->assertSame([450000, 480000], StockMovement::query()->where('spare_part_id', $lcd->id)->orderBy('id')->pluck('unit_cost')->all());
        $this->assertSame(450000, $purchase->items()->where('spare_part_id', $lcd->id)->value('unit_cost'));

        $this->get(route('admin.pembelian.show', $purchase))->assertOk()
            ->assertSee('Toko Part Jaya')->assertSee('INV-77')->assertSee('data-purchase-total>Rp 1.650.000<', false);
        $this->get(route('admin.pembelian'))->assertOk()->assertSee('Toko Part Jaya');
        $this->get(route('admin.sparepart.show', $lcd))->assertOk()->assertSee('data-last-cost>Rp 480.000<', false);
    }

    public function test_double_submit_is_recorded_once(): void
    {
        $lcd = $this->part();
        $token = (string) Str::uuid();

        $this->buy([['spare_part_id' => $lcd->id, 'quantity' => 2, 'unit_cost' => 1000]], [], $token);
        $this->buy([['spare_part_id' => $lcd->id, 'quantity' => 2, 'unit_cost' => 1000]], [], $token);

        $this->assertSame(1, Purchase::query()->count());
        $this->assertSame(2, $this->balance($lcd)->available);
    }

    public function test_invalid_purchases_are_rejected_without_changing_stock(): void
    {
        $lcd = $this->part();
        $inactivePart = $this->part('Lama');
        $inactivePart->forceFill(['is_active' => false])->save();
        $inactiveSupplier = Supplier::query()->create(['name' => 'Tutup', 'is_active' => false]);
        $row = ['spare_part_id' => $lcd->id, 'quantity' => 1, 'unit_cost' => 1000];

        $this->buy([$row, $row])->assertSessionHasErrors('items.1.spare_part_id');
        $this->buy([['spare_part_id' => '', 'quantity' => '', 'unit_cost' => '']])->assertSessionHasErrors('items');
        $this->buy([$row], ['purchased_on' => now('Asia/Jakarta')->addDays(2)->toDateString()])->assertSessionHasErrors('purchased_on');
        $this->buy([$row], ['supplier_id' => $inactiveSupplier->id])->assertSessionHasErrors('supplier_id');
        $this->buy([$row, ['spare_part_id' => $inactivePart->id, 'quantity' => 1, 'unit_cost' => 1]])->assertSessionHasErrors('items');
        $this->buy([['spare_part_id' => $lcd->id, 'quantity' => 0, 'unit_cost' => 1000]])->assertSessionHasErrors('items.0.quantity');

        $this->assertSame(0, Purchase::query()->count());
        $this->assertSame(0, StockMovement::query()->count());
    }

    public function test_purchases_are_branch_scoped_and_admin_only(): void
    {
        $lcd = $this->part();
        $this->buy([['spare_part_id' => $lcd->id, 'quantity' => 5, 'unit_cost' => 1000]]);
        $purchase = Purchase::query()->sole();

        $serpong = Branch::factory()->create(['code' => 'NS02']);
        $serpongAdmin = User::factory()->admin()->forBranch($serpong)->create();
        $this->actingAs($serpongAdmin)->get(route('admin.pembelian.show', $purchase))->assertNotFound();
        $this->get(route('admin.pembelian'))->assertOk()->assertDontSee(route('admin.pembelian.show', $purchase));
        $this->buy([['spare_part_id' => $lcd->id, 'quantity' => 1, 'unit_cost' => 9000]]);
        $this->assertSame(1, StockBalance::query()->where('spare_part_id', $lcd->id)->value('available'));

        // Teknisi tidak melihat harga modal & riwayat pembelian (AT-31).
        $technician = User::factory()->teknisi()->create();
        $this->actingAs($technician)->get(route('admin.pembelian'))->assertForbidden();
        $this->get(route('admin.pembelian.show', $purchase))->assertForbidden();
        $this->get(route('admin.supplier'))->assertForbidden();
        $this->post(route('admin.pembelian.store'), [])->assertForbidden();
    }

    public function test_purchase_is_append_only(): void
    {
        $lcd = $this->part();
        $this->buy([['spare_part_id' => $lcd->id, 'quantity' => 1, 'unit_cost' => 1000]]);

        $this->expectException(LogicException::class);
        Purchase::query()->sole()->delete();
    }

    public function test_damaged_stock_is_tracked_separately(): void
    {
        $lcd = $this->part();
        $this->buy([['spare_part_id' => $lcd->id, 'quantity' => 5, 'unit_cost' => 1000]]);
        $move = fn (string $type, int $qty, ?string $reason = 'retak saat dicek') => $this->post(route('admin.sparepart.stok', $lcd), array_filter([
            'type' => $type, 'quantity' => $qty, 'reason' => $reason, 'submission_token' => (string) Str::uuid(),
        ]));

        $move(StockMovementType::TandaiRusak->value, 2)->assertSessionHasNoErrors();
        $this->assertSame(3, $this->balance($lcd)->available);
        $this->assertSame(2, $this->balance($lcd)->damaged);

        $move(StockMovementType::TandaiRusak->value, 1, null)->assertSessionHasErrors('reason');
        $move(StockMovementType::BuangRusak->value, 3)->assertSessionHasErrors('quantity');
        $move(StockMovementType::BuangRusak->value, 2)->assertSessionHasNoErrors();
        $this->assertSame(3, $this->balance($lcd)->available);
        $this->assertSame(0, $this->balance($lcd)->damaged);

        // Pembelian hanya lewat form Pembelian.
        $move(StockMovementType::Pembelian->value, 10)->assertSessionHasErrors('type');
        $this->assertSame(3, $this->balance($lcd)->available);

        $this->get(route('admin.sparepart.show', $lcd))->assertOk()->assertSee('data-damaged>0<', false)->assertSee('Buang barang rusak');
    }

    public function test_supplier_master_is_global_and_never_deleted(): void
    {
        $this->post(route('admin.supplier.store'), ['name' => '  Toko   Part Jaya ', 'phone' => '0812-3456'])->assertSessionHasNoErrors();
        $supplier = Supplier::query()->sole();
        $this->assertSame('Toko Part Jaya', $supplier->name);

        $this->post(route('admin.supplier.store'), ['name' => 'Toko Part Jaya'])->assertSessionHasErrors('name');
        $this->post(route('admin.supplier.store'), ['name' => 'X', 'phone' => 'abc'])->assertSessionHasErrors('phone');
        $this->put(route('admin.supplier.update', $supplier), ['name' => 'Toko Part Jaya', 'address' => 'Glodok'])->assertSessionHasNoErrors();
        $this->assertSame('Glodok', $supplier->fresh()->address);

        $this->patch(route('admin.supplier.toggle', $supplier));
        $this->assertFalse($supplier->fresh()->is_active);
        $this->get(route('admin.pembelian.create'))->assertOk()->assertDontSee('Toko Part Jaya</option>', false);

        // Global: admin cabang lain melihat supplier yang sama.
        $serpong = Branch::factory()->create(['code' => 'NS02']);
        $this->actingAs(User::factory()->admin()->forBranch($serpong)->create())
            ->get(route('admin.supplier'))->assertOk()->assertSee('Toko Part Jaya');
    }
    public function test_stock_in_form_offers_searchable_parts_with_last_cost_and_preselect(): void
    {
        $lcd = $this->part();
        $lcd->forceFill(['cost_price' => 300000])->save();
        $this->buy([['spare_part_id' => $lcd->id, 'quantity' => 2, 'unit_cost' => '350.000']])->assertSessionHasNoErrors();

        $response = $this->get(route('admin.pembelian.create', ['sparepart' => $lcd->id]))->assertOk()
            ->assertSee('id="part-search"', false)
            ->assertSee('Dibeli khusus untuk satu pesanan?');
        $html = $response->getContent();
        preg_match('#<script type="application/json" nonce="[^"]*" id="purchase-parts">(.*?)</script>#s', $html, $parts);
        preg_match('#<script type="application/json" nonce="[^"]*" id="purchase-initial">(.*?)</script>#s', $html, $initial);

        $row = collect(json_decode($parts[1], true))->firstWhere('id', $lcd->id);
        $this->assertSame(['stock' => 2, 'cost' => 350000], ['stock' => $row['stock'], 'cost' => $row['cost']], 'harga beli terakhir cabang ini, bukan modal katalog');
        $this->assertSame($lcd->id, json_decode($initial[1], true)['preselect']);
        $this->get(route('admin.sparepart.show', $lcd))->assertSee('sparepart='.$lcd->id, false);
    }
    public function test_stock_in_updates_catalog_cost_but_backdated_note_does_not_override_newer_price(): void
    {
        $lcd = $this->part();
        $lcd->forceFill(['cost_price' => 110000])->save();

        $this->buy([['spare_part_id' => $lcd->id, 'quantity' => 2, 'unit_cost' => '120.000']])->assertSessionHasNoErrors();
        $this->assertSame(120000, $lcd->fresh()->cost_price, 'harga naik dari supplier → modal katalog ikut');
        $change = \App\Modules\Inventory\Models\SparePartPriceChange::query()->latest('id')->first();
        $this->assertSame(['purchase', 120000], [$change->source, $change->cost_price]);
        $this->get(route('admin.sparepart.show', $lcd))->assertSee('(stok masuk)');

        // Nota lama (kemarin) dicatat belakangan: stok bertambah, modal terbaru tidak ditimpa.
        $this->buy([['spare_part_id' => $lcd->id, 'quantity' => 1, 'unit_cost' => '100.000']], [
            'purchased_on' => now(config('orders.number_timezone'))->subDay()->toDateString(),
        ])->assertSessionHasNoErrors();
        $this->assertSame(120000, $lcd->fresh()->cost_price);
        $this->assertSame(3, $this->balance($lcd)->available);
    }
}
