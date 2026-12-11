<?php

namespace Tests\Feature\Inventory;

use App\Modules\Inventory\Models\DeviceModel;
use App\Modules\Inventory\Models\SparePart;
use App\Modules\Inventory\Models\SparePartCategory;
use App\Modules\Inventory\Models\SparePartPriceChange;
use App\Modules\Orders\Enums\ServiceStatus;
use App\Modules\Orders\Models\Order;
use App\Modules\Orders\Services\AssignmentService;
use App\Modules\Users\Models\User;
use App\Support\Branches\Branch;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Str;
use Tests\TestCase;

/** Harga katalog sparepart (CR-UJI-9): modal, harga pasang normal/terendah, harga toko ITC. */
class SparePartPriceTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->admin = User::factory()->admin()->create(); // NS01 = ITC, jual sparepart lepas
        $this->actingAs($this->admin);
    }

    private function part(string $name = 'LCD OPP A15 · MEETOO', string $category = 'LCD/Layar'): SparePart
    {
        return SparePart::query()->create([
            'spare_part_category_id' => SparePartCategory::query()->where('name', $category)->value('id'),
            'name' => $name,
            'variant' => str_contains($name, ' · ') ? explode(' · ', $name)[1] : null,
        ]);
    }

    /** @param array<string, mixed> $prices */
    private function save(SparePart $part, array $prices): \Illuminate\Testing\TestResponse
    {
        return $this->put(route('admin.sparepart.update', $part), [
            'name' => $part->baseName(),
            'variant' => $part->variant,
            'spare_part_category_id' => $part->spare_part_category_id,
            'min_stock' => 2,
            'is_active' => 1,
        ] + $prices);
    }

    public function test_admin_sets_prices_with_rupiah_formatting_and_history_is_kept(): void
    {
        $part = $this->part();

        $this->save($part, ['cost_price' => '95.000', 'install_price' => 'Rp 200.000', 'install_price_min' => '180000', 'shop_price' => '100.000'])
            ->assertSessionHasNoErrors();

        $part->refresh();
        $this->assertSame([95000, 200000, 180000, 100000], [$part->cost_price, $part->install_price, $part->install_price_min, $part->shop_price]);
        $this->assertSame($this->admin->id, $part->prices_updated_by);
        $this->assertSame(1, SparePartPriceChange::query()->count());

        // Simpan tanpa perubahan harga → tidak menambah riwayat.
        $this->save($part, ['cost_price' => '95000', 'install_price' => '200000', 'install_price_min' => '180000', 'shop_price' => '100000']);
        $this->assertSame(1, SparePartPriceChange::query()->count());

        $this->get(route('admin.sparepart.show', $part))->assertOk()
            ->assertSee('data-detail-price="install">Rp 200.000<', false)
            ->assertSee('Riwayat perubahan harga');
    }

    public function test_lowest_price_cannot_exceed_normal_price(): void
    {
        $part = $this->part();

        $this->save($part, ['install_price' => '200000', 'install_price_min' => '250000'])->assertSessionHasErrors('install_price_min');
        $this->assertNull($part->fresh()->install_price);
    }

    public function test_store_without_parts_sales_hides_shop_price_and_keeps_it(): void
    {
        $part = $this->part();
        $this->save($part, ['install_price' => '200000', 'shop_price' => '100000']);

        $serpong = User::factory()->admin()->forBranch(Branch::factory()->create(['code' => 'NS02', 'name' => 'Nayla Serpong']))->create();
        $this->actingAs($serpong);

        $this->get(route('admin.sparepart'))->assertOk()->assertDontSee('data-price="shop"', false)->assertSee('Rp 200.000');
        $this->get(route('admin.sparepart.edit', $part))->assertOk()->assertDontSee('name="shop_price"', false);

        $this->save($part, ['install_price' => '210000'])->assertSessionHasNoErrors();
        $this->assertSame([210000, 100000], [$part->fresh()->install_price, $part->fresh()->shop_price]);
    }

    public function test_catalog_list_has_category_and_brand_tabs_with_prices(): void
    {
        $lcd = $this->part();
        $battery = $this->part('BATT IPHONE 11 · MAC+', 'Baterai');
        $this->save($lcd, ['install_price' => '200000', 'install_price_min' => '180000']);
        $lcd->deviceModels()->attach(DeviceModel::query()->create(['brand' => 'OPPO', 'name' => 'A15'])->id);
        $battery->deviceModels()->attach(DeviceModel::query()->create(['brand' => 'Apple', 'name' => 'iPhone 11'])->id);

        $this->get(route('admin.sparepart'))->assertOk()
            ->assertSee('data-category-chip="'.$lcd->spare_part_category_id.'"', false)
            ->assertSee('data-brand-chip="OPPO"', false)
            ->assertSee('nego min Rp 180.000')
            ->assertSee('data-price="shop"', false)
            ->assertSee('Belum ada harga');

        $this->get(route('admin.sparepart', ['merek' => 'oppo']))->assertOk()
            ->assertSee('data-part-row="'.$lcd->id.'"', false)->assertDontSee('data-part-row="'.$battery->id.'"', false);
        $this->get(route('admin.sparepart', ['kategori' => $battery->spare_part_category_id]))->assertOk()
            ->assertSee('data-part-row="'.$battery->id.'"', false)->assertDontSee('data-part-row="'.$lcd->id.'"', false)
            ->assertSee('data-brand-chip="Apple"', false)->assertDontSee('data-brand-chip="OPPO"', false);
    }

    public function test_import_updates_prices_of_existing_parts(): void
    {
        $part = $this->part();
        $csv = "Nama barang;Kategori;Merek/Kualitas;Harga modal;Harga pasang;Harga pasang terendah;Harga toko\r\n"
            ."LCD OPP A15;LCD/Layar;MEETOO;95000;200.000;180000;100000\r\n";

        $response = $this->post(route('admin.sparepart.import.upload'), [
            'file' => UploadedFile::fake()->createWithContent('harga.csv', $csv), 'mode' => 'stok_awal',
        ]);
        preg_match('#/import/([0-9a-f-]{36})#', (string) $response->headers->get('Location'), $m);

        $this->get(route('admin.sparepart.import.preview', $m[1]))->assertOk()->assertSee('data-import-priced>1<', false);
        $this->post(route('admin.sparepart.import.store', $m[1]))->assertSessionHasNoErrors();

        $part->refresh();
        $this->assertSame([95000, 200000, 180000, 100000], [$part->cost_price, $part->install_price, $part->install_price_min, $part->shop_price]);
        $this->assertSame('import', SparePartPriceChange::query()->sole()->source);
        $this->assertNull($part->branchBalance, 'tanpa Jumlah → tidak ada stok');
    }

    public function test_diagnosis_part_options_carry_install_price_for_estimate(): void
    {
        $part = $this->part();
        $this->save($part, ['install_price' => '200000', 'install_price_min' => '180000']);

        $other = $this->part('LCD IP 11 · OLED');
        $part->deviceModels()->attach(DeviceModel::query()->create(['brand' => 'OPPO', 'name' => 'A15'])->id);

        $technician = User::factory()->teknisi()->create();
        $order = Order::factory()->create(['device_brand' => 'oppo', 'device_model' => 'A15']);
        app(AssignmentService::class)->assign($order, $technician, $this->admin);
        $this->post(route('admin.diagnosis.mulai', $order))->assertSessionHasNoErrors();
        $this->assertSame(ServiceStatus::DalamPemeriksaan, $order->fresh()->service_status);

        $html = $this->actingAs($technician)->get(route('teknisi.diagnosis.show', $order))->assertOk()
            ->assertSee('data-price-suggest', false)
            ->assertSee('data-part-input', false)
            ->getContent();

        // CR-UJI-21: data sparepart dikirim sebagai JSON untuk kotak ketik-lalu-klik.
        preg_match('/<script type="application\/json"[^>]*id="part-data"[^>]*>(.*?)<\/script>/s', $html, $m);
        $parts = collect(json_decode($m[1], true))->keyBy('id');
        $mine = $parts[$part->id];
        $this->assertSame(200000, (int) $mine['price']);
        $this->assertSame(180000, (int) $mine['min']);
        $this->assertStringContainsString('Rp 200.000', $mine['meta']);
        // Yang cocok dengan HP pesanan ditandai (tampil paling atas).
        $this->assertTrue($mine['ok']);
        $this->assertFalse($parts[$other->id]['ok']);
        $this->assertSame('lcd opp a15 · meetoo oppo a15', $mine['search']);
        $this->assertStringContainsString('data-device="oppo A15"', $html);
    }

    public function test_quick_price_edit_from_catalog_row_returns_to_same_list(): void
    {
        $part = $this->part();
        $list = route('admin.sparepart', ['tanpa_harga' => 1]);

        $this->get($list)->assertOk()
            ->assertSee('data-part-row="'.$part->id.'"', false)
            ->assertSee('id="price-edit-'.$part->id.'"', false)
            ->assertSee('data-price-edit="'.$part->id.'"', false)
            ->assertSee('data-catalog-results', false)->assertSee('data-catalog-tabs', false); // dimuat ulang sebagian tanpa reload

        $this->from($list)->patch(route('admin.sparepart.harga', $part), [
            '_part' => $part->id, 'install_price' => '250.000', 'install_price_min' => '230.000', 'cost_price' => '120.000', 'shop_price' => '',
        ])->assertRedirect($list.'#part-'.$part->id)->assertSessionHas('status', 'Harga LCD OPP A15 disimpan.');

        $part->refresh();
        $this->assertSame([250000, 230000, 120000, null], [$part->install_price, $part->install_price_min, $part->cost_price, $part->shop_price]);
        $this->get($list)->assertDontSee('data-part-row="'.$part->id.'"', false); // sudah berharga → keluar dari filter

        // Error: form baris itu terbuka lagi dengan pesan.
        $this->from($list)->patch(route('admin.sparepart.harga', $part), ['_part' => $part->id, 'install_price' => '100000', 'install_price_min' => '150000'])
            ->assertSessionHasErrors('install_price_min');
        $this->assertSame(250000, $part->fresh()->install_price);
    }
    public function test_new_quality_is_created_from_existing_part_for_stock_in(): void
    {
        $source = $this->part('LCD IP 11 BLACK+TS · INCELL GX');
        $source->deviceModels()->attach(DeviceModel::query()->create(['brand' => 'Apple', 'name' => 'iPhone 11'])->id);

        $response = $this->postJson(route('admin.sparepart.kualitas', $source), ['variant' => '  OLED   ZY ', 'cost_price' => '250.000'])
            ->assertCreated()
            ->assertJson(['name' => 'LCD IP 11 BLACK+TS · OLED ZY', 'base' => 'LCD IP 11 BLACK+TS', 'variant' => 'OLED ZY', 'cost' => 250000, 'stock' => 0, 'brands' => ['Apple']]);

        $new = SparePart::query()->findOrFail($response->json('id'));
        $this->assertSame([$source->spare_part_category_id, ['Apple iPhone 11']], [$new->spare_part_category_id, $new->deviceModels->map->label()->all()]);
        $this->assertSame(250000, $new->cost_price);

        // Kualitas yang sama untuk barang yang sama ditolak; kosong ditolak.
        $this->postJson(route('admin.sparepart.kualitas', $source), ['variant' => 'oled zy'])->assertUnprocessable()->assertJsonValidationErrors('full_name');
        $this->postJson(route('admin.sparepart.kualitas', $source), ['variant' => ''])->assertUnprocessable()->assertJsonValidationErrors('variant');

        // Data pilih di Stok Masuk memisahkan nama barang dan kualitas.
        $html = $this->get(route('admin.pembelian.create'))->assertOk()->getContent();
        preg_match('#id="purchase-parts">(.*?)</script>#s', $html, $parts);
        preg_match('#id="purchase-initial">(.*?)</script>#s', $html, $initial);
        $row = collect(json_decode($parts[1], true))->firstWhere('id', $source->id);
        $this->assertSame(['LCD IP 11 BLACK+TS', 'INCELL GX'], [$row['base'], $row['variant']]);
        $this->assertStringEndsWith('/sparepart/0/kualitas', json_decode($initial[1], true)['variantUrl']);
    }
}
