<?php

namespace Tests\Feature\Inventory;

use App\Modules\Inventory\Models\SparePart;
use App\Modules\Inventory\Models\SparePartCategory;
use App\Modules\Users\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Slice 13A — Merek/Kualitas (keputusan 1a): tiap varian = sparepart sendiri, nama lengkap
 * "LCD iPhone 11 · GX Incell"; kategori Tombol dipecah Luar/Dalam (5a).
 */
class SparePartVariantTest extends TestCase
{
    use RefreshDatabase;

    private int $lcd;

    protected function setUp(): void
    {
        parent::setUp();
        $this->actingAs(User::factory()->admin()->create());
        $this->lcd = (int) SparePartCategory::query()->where('name', 'LCD/Layar')->value('id');
    }

    private function create(string $name, ?string $variant): \Illuminate\Testing\TestResponse
    {
        return $this->post(route('admin.sparepart.store'), [
            'name' => $name, 'variant' => $variant, 'spare_part_category_id' => $this->lcd, 'min_stock' => 2, 'is_active' => '1',
        ]);
    }

    public function test_each_brand_or_quality_is_its_own_spare_part(): void
    {
        $this->get(route('admin.sparepart.create'))->assertOk()
            ->assertSee('id="variant"', false)->assertSee('name="min_stock" min="0" max="100000" required value="2"', false);

        $this->create(' LCD  iPhone 11 ', ' GX   Incell ')->assertSessionHasNoErrors();
        $this->create('LCD iPhone 11', 'Original')->assertSessionHasNoErrors();
        $this->create('LCD iPhone 11', null)->assertSessionHasNoErrors();

        $this->assertSame(
            ['LCD iPhone 11', 'LCD iPhone 11 · GX Incell', 'LCD iPhone 11 · Original'],
            SparePart::query()->orderBy('name')->pluck('name')->all(),
        );
        $gx = SparePart::query()->where('variant', 'GX Incell')->sole();
        $this->assertSame('LCD iPhone 11', $gx->baseName());

        // Form edit menampilkan nama barang tanpa merek; ganti merek → nama lengkap ikut.
        $this->get(route('admin.sparepart.edit', $gx))->assertOk()
            ->assertSee('value="LCD iPhone 11"', false)->assertSee('value="GX Incell"', false);
        $this->put(route('admin.sparepart.update', $gx), [
            'name' => 'LCD iPhone 11', 'variant' => 'GX Hard OLED', 'spare_part_category_id' => $this->lcd, 'min_stock' => 2, 'is_active' => '1',
        ])->assertSessionHasNoErrors();
        $this->assertSame('LCD iPhone 11 · GX Hard OLED', $gx->fresh()->name);

        // Kombinasi sama ditolak; tanda pemisah tidak boleh diketik.
        $this->create('LCD iPhone 11', 'GX Hard OLED')->assertSessionHasErrors('full_name');
        $this->create('LCD iPhone 11 · GX', null)->assertSessionHasErrors('name');

        // Pencarian katalog menemukan merek; katalog menampilkan merek di kolom Kualitas sendiri.
        $this->get(route('admin.sparepart', ['q' => 'OLED']))->assertOk()
            ->assertSee('<span class="variant-tag">GX Hard OLED</span>', false)
            ->assertDontSee('LCD iPhone 11 · Original');
    }

    public function test_catalog_search_matches_every_word_across_name_models_and_aliases(): void
    {
        $battery = (int) SparePartCategory::query()->where('name', 'Baterai')->value('id');
        $lcdY = SparePart::query()->create(['spare_part_category_id' => $this->lcd, 'name' => 'LCD Y20/Y21/Y22 · MEETOO', 'variant' => 'MEETOO', 'min_stock' => 0]);
        $batt = SparePart::query()->create(['spare_part_category_id' => $battery, 'name' => 'BATT BN-55', 'min_stock' => 0]);
        $other = SparePart::query()->create(['spare_part_category_id' => $this->lcd, 'name' => 'LCD SM A022', 'min_stock' => 0]);
        $model = \App\Modules\Inventory\Models\DeviceModel::query()->create(['brand' => 'Xiaomi', 'name' => 'Redmi Note 9S']);
        $batt->deviceModels()->attach($model);

        // Kata tidak harus berurutan: "lcd y21" menemukan "LCD Y20/Y21/…".
        $this->get(route('admin.sparepart', ['q' => 'lcd y21']))->assertOk()
            ->assertSee('LCD Y20/<wbr>Y21/<wbr>Y22', false)->assertDontSee('LCD SM A022');

        // Model HP yang terhubung ikut dicari; "batre" juga mencari singkatan "batt".
        $this->get(route('admin.sparepart', ['q' => 'batre note 9s']))->assertOk()
            ->assertSee('BATT BN-55')->assertDontSee('LCD Y20');

        // "samsung" mencari singkatan "sm".
        $this->get(route('admin.sparepart', ['q' => 'lcd samsung']))->assertOk()
            ->assertSee('LCD SM A022')->assertDontSee('LCD Y20');
    }

    public function test_button_category_is_split_into_outer_and_inner(): void
    {
        $names = SparePartCategory::query()->pluck('name')->all();
        $this->assertContains('Tombol Luar', $names);
        $this->assertContains('Tombol Dalam', $names);
        $this->assertNotContains('Tombol', $names);
    }
}
