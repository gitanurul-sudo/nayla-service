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

        // Pencarian katalog menemukan merek.
        $this->get(route('admin.sparepart', ['q' => 'OLED']))->assertOk()->assertSee('LCD iPhone 11 · GX Hard OLED');
    }

    public function test_button_category_is_split_into_outer_and_inner(): void
    {
        $names = SparePartCategory::query()->pluck('name')->all();
        $this->assertContains('Tombol Luar', $names);
        $this->assertContains('Tombol Dalam', $names);
        $this->assertNotContains('Tombol', $names);
    }
}
