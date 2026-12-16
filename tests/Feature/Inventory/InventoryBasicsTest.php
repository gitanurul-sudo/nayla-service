<?php

namespace Tests\Feature\Inventory;

use App\Modules\Customers\Models\Customer;
use App\Modules\Inventory\Enums\StockMovementType;
use App\Modules\Inventory\Models\DeviceModel;
use App\Modules\Inventory\Models\SparePart;
use App\Modules\Inventory\Models\SparePartCategory;
use App\Modules\Inventory\Models\StockBalance;
use App\Modules\Inventory\Models\StockMovement;
use App\Modules\Inventory\Queries\CatalogOptions;
use App\Modules\Users\Models\User;
use App\Support\Branches\Branch;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/**
 * Inventori Dasar: katalog global (OD-06/07), kategori awal (OD-15), stok per cabang +
 * ledger (§14.4.5/§14.4.6, FR-ADM-INV-01/02/05/06/07/11), dan pengecualian disetujui:
 * Admin MELIHAT stok semua cabang aktif (baca saja).
 */
class InventoryBasicsTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        $this->admin = User::factory()->admin()->create();
        $this->actingAs($this->admin);
    }

    private function part(string $name = 'LCD iPhone 11 Original'): SparePart
    {
        return SparePart::query()->create([
            'spare_part_category_id' => SparePartCategory::query()->where('name', 'LCD/Layar')->value('id'),
            'name' => $name,
            'min_stock' => 1,
            'is_active' => true,
        ]);
    }

    private function move(SparePart $part, string $type, int $quantity, ?string $reason = null, ?string $token = null): TestResponse
    {
        return $this->post(route('admin.sparepart.stok', $part), array_filter([
            'type' => $type, 'quantity' => $quantity, 'reason' => $reason, 'submission_token' => $token ?? (string) Str::uuid(),
        ], fn ($value) => $value !== null));
    }

    // ---- katalog & data master ---------------------------------------------------

    public function test_default_categories_are_seeded(): void
    {
        $this->assertEqualsCanonicalizing(
            ['Aksesoris', 'Baterai', 'Kamera', 'Konektor Cas', 'LCD/Layar', 'Lainnya', 'Mesin/IC', 'Speaker/Mic', 'Tombol Dalam', 'Tombol Luar'],
            SparePartCategory::query()->pluck('name')->all(),
        );
    }

    public function test_admin_creates_spare_part_with_compatible_models(): void
    {
        $ip11 = DeviceModel::query()->create(['brand' => 'iPhone', 'name' => '11']);
        $ip11pro = DeviceModel::query()->create(['brand' => 'iPhone', 'name' => '11 Pro']);
        $category = SparePartCategory::query()->where('name', 'LCD/Layar')->value('id');

        $this->post(route('admin.sparepart.store'), [
            'name' => '  LCD iPhone 11   Original ', 'sku' => 'LCD-IP11', 'spare_part_category_id' => $category,
            'min_stock' => 2, 'device_model_ids' => [$ip11->id, $ip11pro->id], 'is_active' => '1',
        ])->assertSessionHasNoErrors();

        $part = SparePart::query()->sole();
        $this->assertSame('LCD iPhone 11 Original', $part->name);
        $this->assertEqualsCanonicalizing([$ip11->id, $ip11pro->id], $part->deviceModels()->pluck('device_models.id')->all());

        // Nama unik termasuk nonaktif; kategori nonaktif ditolak.
        $this->post(route('admin.sparepart.store'), ['name' => 'LCD iPhone 11 Original', 'spare_part_category_id' => $category, 'min_stock' => 0])
            ->assertSessionHasErrors('full_name');
        $inactive = SparePartCategory::query()->create(['name' => 'Lama']);
        $inactive->forceFill(['is_active' => false])->save();
        $this->post(route('admin.sparepart.store'), ['name' => 'Baru', 'spare_part_category_id' => $inactive->id, 'min_stock' => 0])
            ->assertSessionHasErrors('spare_part_category_id');

        $this->get(route('admin.sparepart', ['model' => $ip11pro->id]))->assertOk()->assertSee('LCD iPhone 11 Original');
    }

    public function test_master_data_add_toggle_and_cache_refresh(): void
    {
        $options = app(CatalogOptions::class);
        $this->assertFalse($options->categories()->contains('name', 'Flexible'));

        $this->post(route('admin.master-sparepart.kategori.store'), ['name' => 'Flexible'])->assertSessionHasNoErrors();
        $this->post(route('admin.master-sparepart.kategori.store'), ['name' => 'Flexible'])->assertSessionHasErrors('name');
        $this->post(route('admin.master-sparepart.model.store'), ['brand' => 'Samsung', 'name' => 'A54'])->assertSessionHasNoErrors();
        $this->post(route('admin.master-sparepart.model.store'), ['brand' => 'Samsung', 'name' => 'A54'])->assertSessionHasErrors('name');

        $this->assertTrue($options->categories()->contains('name', 'Flexible'));
        $this->assertTrue($options->deviceModels()->contains('name', 'A54'));

        $flexible = SparePartCategory::query()->where('name', 'Flexible')->sole();
        $this->patch(route('admin.master-sparepart.kategori.toggle', $flexible));
        $this->assertFalse($flexible->fresh()->is_active);
        $this->assertFalse($options->categories()->contains('name', 'Flexible'));

        $this->post(route('admin.master-sparepart.model.store'), ['brand' => 'OPPO', 'name' => 'A5s'])->assertSessionHasNoErrors();

        $this->get(route('admin.master-sparepart'))->assertOk()->assertSee('Flexible')
            ->assertSee('data-brand-chip="Samsung"', false)->assertSee('data-brand-chip="OPPO"', false)
            ->assertSee('A54')->assertSee('A5s');

        // Tab merek menyaring daftar model.
        $this->get(route('admin.master-sparepart', ['merek' => 'samsung']))->assertOk()
            ->assertSee('A54')->assertDontSee('>A5s<', false);
    }

    public function test_order_form_offers_active_device_models_for_search(): void
    {
        DeviceModel::query()->create(['brand' => 'Samsung', 'name' => 'Galaxy A54']);
        DeviceModel::query()->create(['brand' => 'Nokia', 'name' => '3310'])->forceFill(['is_active' => false])->save();
        $customer = Customer::factory()->create(['phone' => '+6281234567890']);

        $this->get(route('admin.pesanan.create', ['wa' => '081234567890', 'customer' => $customer->id]))
            ->assertOk()
            ->assertSee('id="device_search"', false)
            ->assertSee('["Samsung","Galaxy A54"]')
            ->assertDontSee('3310');
    }

    // ---- stok & ledger ------------------------------------------------------------

    public function test_initial_stock_once_then_reasoned_adjustments(): void
    {
        $part = $this->part();

        $this->move($part, 'stok_awal', 3)->assertSessionHasNoErrors();
        $this->move($part, 'stok_awal', 5)->assertSessionHasErrors('type');
        $this->move($part, 'penyesuaian_masuk', 2)->assertSessionHasErrors('reason');
        $this->move($part, 'penyesuaian_keluar', 1, 'Rusak saat dipasang')->assertSessionHasNoErrors();
        $this->move($part, 'penyesuaian_keluar', 10, 'Hitung ulang')->assertSessionHasErrors('quantity');
        $this->move($part, 'penyesuaian_masuk', 0, 'x')->assertSessionHasErrors('quantity');

        $this->assertSame(2, StockBalance::query()->where('spare_part_id', $part->id)->value('available'));
        $this->assertSame([[3, 3], [-1, 2]], StockMovement::query()->orderBy('id')->get()->map(fn ($m) => [$m->quantity, $m->balance_after])->all());

        $this->get(route('admin.sparepart.show', $part))->assertOk()->assertSee('Rusak saat dipasang')->assertSee($this->admin->name);
    }

    public function test_double_submit_with_same_token_records_once(): void
    {
        $part = $this->part();
        $token = (string) Str::uuid();

        $this->move($part, 'stok_awal', 4, null, $token);
        $this->move($part, 'stok_awal', 4, null, $token)->assertSessionHasNoErrors();

        $this->assertSame(1, StockMovement::query()->count());
        $this->assertSame(4, StockBalance::query()->where('spare_part_id', $part->id)->value('available'));
    }

    public function test_ledger_is_append_only(): void
    {
        $part = $this->part();
        $this->move($part, 'stok_awal', 1);

        $this->expectException(\LogicException::class);
        StockMovement::query()->sole()->delete();
    }

    public function test_low_stock_filter_shows_empty_and_below_minimum(): void
    {
        $empty = $this->part('Baterai A');
        $low = $this->part('Baterai B');
        $plenty = $this->part('Baterai C');
        $this->move($low, 'stok_awal', 1);
        $this->move($plenty, 'stok_awal', 9);

        $this->get(route('admin.sparepart', ['menipis' => 1]))
            ->assertOk()
            ->assertSee($empty->name)
            ->assertSee($low->name)
            ->assertDontSee($plenty->name);
    }

    // ---- pengecualian: lihat stok semua cabang (baca saja) -----------------------

    public function test_admin_sees_stock_of_other_active_branches_read_only(): void
    {
        $part = $this->part();
        $this->move($part, 'stok_awal', 0 + 1);

        $serpong = Branch::factory()->create(['code' => 'NS02', 'name' => 'Serpong']);
        $closed = Branch::factory()->inactive()->create(['code' => 'NS09', 'name' => 'Tutup']);
        $serpongAdmin = User::factory()->admin()->forBranch($serpong)->create(['name' => 'Admin Serpong']);

        $this->actingAs($serpongAdmin);
        $this->move($part, 'stok_awal', 2)->assertSessionHasNoErrors();
        $this->move($part, 'penyesuaian_masuk', 1, 'Rahasia Serpong')->assertSessionHasNoErrors();

        // Admin ITC (NS01) melihat Serpong punya 3, tanpa riwayat/alasan/petugas Serpong.
        $this->actingAs($this->admin);
        $html = $this->get(route('admin.sparepart.show', $part))
            ->assertOk()
            ->assertDontSee('Rahasia Serpong')
            ->assertDontSee('Admin Serpong')
            ->assertDontSee('NS09')
            ->getContent();
        $this->assertStringContainsString('data-branch-stock="NS01">1<', $html);
        $this->assertStringContainsString('data-branch-stock="NS02">3<', $html);

        $this->get(route('admin.sparepart'))->assertSee('Serpong 3');

        // Mutasi dari Admin ITC selalu masuk cabang ITC, tidak bisa mengubah Serpong.
        $this->move($part, 'penyesuaian_masuk', 5, 'Tambah', null)->assertSessionHasNoErrors();
        $balances = StockBalance::query()->withoutGlobalScopes()->where('spare_part_id', $part->id)->pluck('available', 'branch_id');
        $this->assertSame(6, $balances[$this->admin->branch_id]);
        $this->assertSame(3, $balances[$serpong->id]);
        unset($closed);
    }

    public function test_admin_sets_min_stock_from_the_detail_page(): void
    {
        $part = $this->part();

        $this->get(route('admin.sparepart.show', $part))
            ->assertOk()
            ->assertSee('data-min-stock-form', false)
            ->assertSee('Stok minimum (semua cabang)');

        $this->patch(route('admin.sparepart.stok-minimum', $part), ['min_stock' => 5])
            ->assertRedirect(route('admin.sparepart.show', $part))
            ->assertSessionHas('status');
        $this->assertSame(5, $part->fresh()->min_stock);

        $this->patch(route('admin.sparepart.stok-minimum', $part), ['min_stock' => -1])->assertSessionHasErrors('min_stock');
        $this->patch(route('admin.sparepart.stok-minimum', $part), ['min_stock' => 'dua'])->assertSessionHasErrors('min_stock');
        $this->assertSame(5, $part->fresh()->min_stock);

        $this->actingAs(User::factory()->teknisi()->create());
        $this->patch(route('admin.sparepart.stok-minimum', $part), ['min_stock' => 9])->assertForbidden();
        $this->assertSame(5, $part->fresh()->min_stock);
    }

    public function test_bulk_min_stock_per_category_only_touches_unset_parts_by_default(): void
    {
        $lcd = SparePartCategory::query()->where('name', 'LCD/Layar')->value('id');
        $other = SparePartCategory::query()->where('name', '!=', 'LCD/Layar')->value('id');
        $unset = SparePart::query()->create(['spare_part_category_id' => $lcd, 'name' => 'LCD A', 'min_stock' => 0, 'is_active' => true]);
        $manual = SparePart::query()->create(['spare_part_category_id' => $lcd, 'name' => 'LCD B', 'min_stock' => 5, 'is_active' => true]);
        $elsewhere = SparePart::query()->create(['spare_part_category_id' => $other, 'name' => 'Lain C', 'min_stock' => 0, 'is_active' => true]);

        $this->get(route('admin.master-sparepart'))->assertOk()->assertSee('data-min-stock-bulk="'.$lcd.'"', false)->assertSee('hanya yang masih 0 (1/2)');

        $this->patch(route('admin.master-sparepart.kategori.stok-minimum', $lcd), ['min_stock' => 2, 'only_unset' => '1'])
            ->assertSessionHas('status', fn ($m) => str_contains($m, 'ke 1 sparepart'));
        $this->assertSame([2, 5, 0], [$unset->fresh()->min_stock, $manual->fresh()->min_stock, $elsewhere->fresh()->min_stock]);

        // Tanpa centang: semua sparepart kategori itu ikut, kategori lain tidak.
        $this->patch(route('admin.master-sparepart.kategori.stok-minimum', $lcd), ['min_stock' => 3]);
        $this->assertSame([3, 3, 0], [$unset->fresh()->min_stock, $manual->fresh()->min_stock, $elsewhere->fresh()->min_stock]);

        $this->patch(route('admin.master-sparepart.kategori.stok-minimum', $lcd), ['min_stock' => -1])->assertSessionHasErrors('min_stock');
        $this->actingAs(User::factory()->teknisi()->create());
        $this->patch(route('admin.master-sparepart.kategori.stok-minimum', $lcd), ['min_stock' => 9])->assertForbidden();
        $this->assertSame(3, $unset->fresh()->min_stock);
    }

    public function test_teknisi_and_guest_cannot_open_inventory_admin(): void
    {
        $part = $this->part();

        $this->actingAs(User::factory()->teknisi()->create());
        $this->get(route('admin.sparepart'))->assertForbidden();
        $this->move($part, 'stok_awal', 1)->assertForbidden();

        auth()->logout();
        $this->get(route('admin.sparepart.show', $part))->assertRedirect(route('login'));
        $this->assertSame(0, StockMovement::query()->withoutGlobalScopes()->count());
    }

    public function test_spare_part_is_deactivated_not_deleted(): void
    {
        $part = $this->part();

        $this->put(route('admin.sparepart.update', $part), [
            'name' => $part->name, 'spare_part_category_id' => $part->spare_part_category_id, 'min_stock' => 1, 'is_active' => '0',
        ])->assertSessionHasNoErrors();

        $this->assertFalse($part->fresh()->is_active);
        $this->get(route('admin.sparepart'))->assertSee('pill-neutral">Nonaktif', false);
        $this->assertSame(StockMovementType::cases()[0], StockMovementType::StokAwal);
    }
}
