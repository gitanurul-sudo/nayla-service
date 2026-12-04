<?php

namespace Tests\Feature\Owner;

use App\Modules\Inventory\Models\SparePart;
use App\Modules\Inventory\Models\SparePartCategory;
use App\Modules\Inventory\Models\StockBalance;
use App\Modules\Inventory\Models\StockMovement;
use App\Modules\Inventory\Models\StockTransfer;
use App\Modules\Purchases\Models\Purchase;
use App\Modules\Users\Models\User;
use App\Support\Branches\Branch;
use App\Support\Branches\StaffBranchScope;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * Slice 13A (keputusan 3a) — Owner mengelola sparepart & stok toko mana pun lewat /owner/toko/{kode}:
 * halaman dan controller sama dengan Admin; cabang = toko yang dipilih (OwnerActsForBranch).
 */
class OwnerManagesStockTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    private User $itcAdmin;

    private Branch $itc;

    private Branch $serpong;

    private SparePart $battery;

    protected function setUp(): void
    {
        parent::setUp();
        $this->itc = Branch::query()->where('code', 'NS01')->firstOrFail();
        $this->serpong = Branch::factory()->create(['code' => 'NS02', 'name' => 'Nayla Service – Serpong']);
        Branch::factory()->inactive()->create(['code' => 'NS03', 'name' => 'Nayla Service – Cisauk']);
        $this->owner = User::factory()->owner()->create();
        $this->itcAdmin = User::factory()->admin()->create();
        $this->battery = SparePart::query()->create([
            'spare_part_category_id' => SparePartCategory::query()->where('name', 'Baterai')->value('id'),
            'name' => 'Baterai iPhone 11', 'is_active' => true,
        ]);
    }

    private function balance(Branch $branch): ?StockBalance
    {
        return StockBalance::query()->withoutGlobalScope(StaffBranchScope::class)
            ->where('branch_id', $branch->id)->where('spare_part_id', $this->battery->id)->first();
    }

    public function test_owner_records_stock_for_the_chosen_store_only(): void
    {
        $this->actingAs($this->owner);

        $this->get(route('owner.toko.sparepart', ['branch' => 'NS02']))->assertOk()
            ->assertSee('Anda mengelola stok')
            ->assertSee('data-store-switch="NS01"', false)
            ->assertSee('/owner/toko/NS02/sparepart/'.$this->battery->id, false)
            ->assertDontSee('/admin/sparepart', false);

        $this->post(route('owner.toko.sparepart.stok', ['branch' => 'NS02', 'sparePart' => $this->battery]), [
            'type' => 'stok_awal', 'quantity' => 5, 'submission_token' => (string) Str::uuid(),
        ])->assertRedirect(route('owner.toko.sparepart.show', ['branch' => 'NS02', 'sparePart' => $this->battery]));

        $this->assertSame(5, $this->balance($this->serpong)?->available);
        $this->assertNull($this->balance($this->itc));
        $movement = StockMovement::query()->withoutGlobalScope(StaffBranchScope::class)->sole();
        $this->assertSame([$this->serpong->id, $this->owner->id], [(int) $movement->branch_id, (int) $movement->created_by]);

        // Admin ITC tetap hanya melihat stok tokonya sendiri.
        $this->actingAs($this->itcAdmin);
        $this->get(route('admin.sparepart.show', $this->battery))->assertOk()
            ->assertDontSee('/owner/toko/', false);
    }

    public function test_owner_purchases_and_transfers_between_stores(): void
    {
        $this->actingAs($this->owner);

        $this->post(route('owner.toko.pembelian.store', ['branch' => 'NS01']), [
            'purchased_on' => now('Asia/Jakarta')->toDateString(),
            'items' => [['spare_part_id' => $this->battery->id, 'quantity' => 10, 'unit_cost' => '150000']],
            'submission_token' => (string) Str::uuid(),
        ])->assertSessionHasNoErrors();

        $purchase = Purchase::query()->withoutGlobalScope(StaffBranchScope::class)->sole();
        $this->assertSame([$this->itc->id, $this->owner->id], [(int) $purchase->branch_id, (int) $purchase->created_by]);
        $this->assertSame(10, $this->balance($this->itc)->available);

        // Detail pembelian hanya lewat toko pemiliknya (model di URL dicari di konteks toko).
        $this->get(route('owner.toko.pembelian.show', ['branch' => 'NS01', 'purchase' => $purchase->id]))->assertOk();
        $this->get(route('owner.toko.pembelian.show', ['branch' => 'NS02', 'purchase' => $purchase->id]))->assertNotFound();

        // Kirim ITC → Serpong, lalu terima atas nama Serpong.
        $this->post(route('owner.toko.transfer-stok.store', ['branch' => 'NS01']), [
            'lines' => [['to_branch_id' => $this->serpong->id, 'spare_part_id' => $this->battery->id, 'quantity' => 4]],
            'batch_token' => (string) Str::uuid(),
        ])->assertRedirect(route('owner.toko.transfer-stok', ['branch' => 'NS01']));
        $transfer = StockTransfer::query()->sole();

        $this->post(route('owner.toko.transfer-stok.terima', ['branch' => 'NS02', 'transfer' => $transfer->id]))
            ->assertRedirect(route('owner.toko.transfer-stok', ['branch' => 'NS02']));

        $this->assertSame(6, $this->balance($this->itc)->available);
        $this->assertSame(4, $this->balance($this->serpong)->available);
    }

    public function test_owner_manages_the_global_catalog(): void
    {
        $this->actingAs($this->owner);
        $category = SparePartCategory::query()->where('name', 'Tombol Dalam')->value('id');

        $this->post(route('owner.toko.sparepart.store', ['branch' => 'NS02']), [
            'name' => 'Flexible Power Samsung A15', 'variant' => 'Original', 'spare_part_category_id' => $category,
            'min_stock' => 2, 'is_active' => '1',
        ])->assertSessionHasNoErrors();

        $part = SparePart::query()->where('variant', 'Original')->sole();
        $this->assertSame('Flexible Power Samsung A15 · Original', $part->name);
        // Setelah simpan kembali ke halaman Owner untuk toko yang sama.
        $this->get(route('owner.kelola-stok'))->assertRedirect(route('owner.toko.sparepart', ['branch' => 'NS01']));
        $this->get(route('owner.stok.part', $this->battery))->assertOk()
            ->assertSee('data-manage-part="NS02"', false);
    }

    public function test_store_route_rules(): void
    {
        $this->actingAs($this->owner);
        $this->get('/owner/toko/NS03/sparepart')->assertNotFound();  // toko nonaktif
        $this->get('/owner/toko/NS99/sparepart')->assertNotFound();  // tidak ada
        $this->get('/owner/toko/xx/sparepart')->assertNotFound();    // format salah

        $this->actingAs($this->itcAdmin);
        $this->get(route('owner.toko.sparepart', ['branch' => 'NS01']))->assertForbidden();

        auth()->logout();
        $this->get(route('owner.toko.sparepart', ['branch' => 'NS01']))->assertRedirect(route('login'));
    }
}
