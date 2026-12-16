<?php

namespace Tests\Feature\Owner;

use App\Modules\Inventory\Models\SparePart;
use App\Modules\Inventory\Models\SparePartCategory;
use App\Modules\Inventory\Services\StockMovementService;
use App\Modules\Users\Models\User;
use App\Support\Audit\AuditLog;
use App\Support\Branches\Branch;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * Slice 12A — Owner melihat stok sparepart semua cabang, daftar belanja, perkiraan habis (5d), dan
 * riwayat harga modal (5e). Stok minimum satu angka untuk semua cabang, default 2 (keputusan 1).
 */
class OwnerStockTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    private User $itcAdmin;

    private Branch $serpong;

    private SparePart $battery;

    private SparePart $screenGuard;

    protected function setUp(): void
    {
        parent::setUp();

        $this->serpong = Branch::factory()->create(['code' => 'NS02', 'name' => 'Nayla Service – Serpong']);
        $this->owner = User::factory()->owner()->create();
        $this->itcAdmin = User::factory()->admin()->create();

        $category = fn (string $name) => SparePartCategory::query()->where('name', $name)->value('id');
        $this->battery = SparePart::query()->create(['spare_part_category_id' => $category('Baterai'), 'name' => 'Baterai iPhone 11', 'is_active' => true]);
        $this->screenGuard = SparePart::query()->create(['spare_part_category_id' => $category('Aksesoris'), 'name' => 'Antigores Samsung A15', 'is_active' => true]);

        // ITC: baterai dibeli 2x (harga naik), dipakai 15; antigores dibeli 30, dipakai 25.
        $this->actingAs($this->itcAdmin);
        $this->purchase($this->battery, 20, 150000, now('Asia/Jakarta')->subDays(10));
        $this->purchase($this->battery, 5, 165000, now('Asia/Jakarta'));
        $this->purchase($this->screenGuard, 30, 5000, now('Asia/Jakarta')->subDays(5));
        $this->use($this->battery, 15);
        $this->use($this->screenGuard, 25);
    }

    private function purchase(SparePart $part, int $quantity, int $cost, $date): void
    {
        $this->post(route('admin.pembelian.store'), [
            'purchased_on' => $date->toDateString(),
            'items' => [['spare_part_id' => $part->id, 'quantity' => $quantity, 'unit_cost' => (string) $cost]],
            'submission_token' => (string) Str::uuid(),
        ])->assertSessionHasNoErrors();
    }

    private function use(SparePart $part, int $quantity): void
    {
        DB::transaction(fn () => app(StockMovementService::class)->recordUsage($part, $quantity, 'Servis', $this->itcAdmin, (string) Str::uuid()));
    }

    public function test_minimum_stock_defaults_to_two_and_accessories_category_exists(): void
    {
        $this->assertSame(2, (new SparePart)->min_stock);
        $this->assertSame(2, $this->battery->fresh()->min_stock);
        $this->assertTrue(SparePartCategory::query()->where('name', 'Aksesoris')->exists());
    }

    public function test_owner_sees_stock_of_every_branch_with_forecast_and_shopping_list(): void
    {
        $this->actingAs($this->owner);
        $response = $this->get(route('owner.stok', ['status' => 'semua']))->assertOk();

        // Baterai ITC: stok 10, pakai 15/30 hari → ±20 hari, aman. Serpong: belum ada stok → habis.
        $response->assertSee('data-stock-row="'.$this->battery->id.'"', false)
            ->assertSee('data-cell="NS01" data-status="aman"', false)
            ->assertSee('±20 hari')
            ->assertSee('data-cell="NS02" data-status="habis"', false);

        // Antigores ITC: stok 5 > min 2 tapi habis ±6 hari lagi → "segera"; saran beli 25 − 5 = 20.
        $html = $response->getContent();
        $this->assertMatchesRegularExpression('/data-stock-row="'.$this->screenGuard->id.'".*?data-cell="NS01" data-status="segera"/s', $html);
        $this->assertMatchesRegularExpression('/data-shopping="NS01".*?data-shopping-item="'.$this->screenGuard->id.'".*?Saran beli 20 pcs/s', $html);
        $this->assertStringContainsString('Rp 100.000', $html); // 20 × Rp 5.000

        // Serpong: semua habis; tanpa harga modal di cabang itu → dicatat "belum punya harga modal".
        $this->assertMatchesRegularExpression('/data-shopping="NS02".*?data-shopping-item="'.$this->battery->id.'".*?Saran beli 4 pcs/s', $html);
        $response->assertSee('2 item belum punya harga modal');

        // Filter default "perlu belanja" + kategori + cari.
        $this->get(route('owner.stok', ['status' => 'segera']))->assertSee('data-stock-row="'.$this->screenGuard->id.'"', false)
            ->assertDontSee('data-stock-row="'.$this->battery->id.'"', false);
        $this->get(route('owner.stok', ['status' => 'semua', 'kategori' => 'Aksesoris']))
            ->assertDontSee('data-stock-row="'.$this->battery->id.'"', false);
        $this->get(route('owner.stok', ['status' => 'semua', 'cari' => 'iphone']))
            ->assertSee('data-stock-row="'.$this->battery->id.'"', false)
            ->assertDontSee('data-stock-row="'.$this->screenGuard->id.'"', false);
        $this->get(route('owner.stok', ['status' => 'ngawur']))->assertSessionHasErrors('status');
    }

    public function test_cards_link_to_filtered_table_and_unstocked_parts_are_not_counted_as_empty(): void
    {
        // Barang katalog yang memang tidak distok (min 0, tidak terpakai) bukan "habis".
        $unstocked = SparePart::query()->create(['spare_part_category_id' => $this->battery->spare_part_category_id, 'name' => 'Backdoor Langka', 'min_stock' => 0, 'is_active' => true]);
        $this->actingAs($this->owner);

        $this->get(route('owner.stok'))->assertOk()
            ->assertSee('data-kpi-link="habis"', false)
            ->assertSee(route('owner.stok', ['status' => 'habis']).'#stok-tabel', false)
            ->assertSee('data-status-chip="menipis"', false)
            ->assertSee('Toko Serpong')
            ->assertDontSee('data-stock-row="'.$unstocked->id.'"', false);

        $this->get(route('owner.stok', ['status' => 'semua']))
            ->assertSee('data-stock-row="'.$unstocked->id.'"', false)
            ->assertSee('data-cell="NS02" data-status="kosong"', false);
        // Pernah distok lalu 0 (tanpa minimum, tanpa pemakaian) tetap "habis".
        $soldOut = SparePart::query()->create(['spare_part_category_id' => $this->battery->spare_part_category_id, 'name' => 'Backdoor Pernah Ada', 'min_stock' => 0, 'is_active' => true]);
        $this->actingAs($this->itcAdmin);
        $this->purchase($soldOut, 1, 50000, now('Asia/Jakarta'));
        $this->post(route('admin.sparepart.stok', $soldOut), [
            'type' => \App\Modules\Inventory\Enums\StockMovementType::TandaiRusak->value, 'quantity' => 1, 'reason' => 'Retak', 'submission_token' => (string) Str::uuid(),
        ])->assertSessionHasNoErrors();
        $this->actingAs($this->owner);

        $this->get(route('owner.stok', ['status' => 'habis']))
            ->assertSee('data-stock-row="'.$soldOut->id.'"', false)
            ->assertDontSee('data-stock-row="'.$unstocked->id.'"', false)
            ->assertSee('data-stock-row="'.$this->battery->id.'"', false); // Serpong habis (min 2)
    }

    public function test_cost_history_and_shopping_csv(): void
    {
        $this->actingAs($this->owner);

        $this->get(route('owner.stok.part', $this->battery))->assertOk()
            ->assertSee('<dd data-cost="last">Rp 165.000</dd>', false)
            ->assertSee('<dd data-cost="min">Rp 150.000</dd>', false)
            ->assertSee('<dd data-cost="average">Rp 153.000</dd>', false) // (20×150k + 5×165k) / 25
            ->assertSee('Naik 10,0% dari sebelumnya')
            ->assertSee('data-part-branch="NS02"', false);

        $csv = $this->get(route('owner.stok.ekspor'))->assertOk()->streamedContent();
        $this->assertStringContainsString('NS01;"Antigores Samsung A15";Aksesoris;5;2;6;20;5000;100000', $csv);
        $this->assertStringContainsString('NS02;"Baterai iPhone 11";Baterai;0;2;;4;;', $csv);
        $this->assertTrue(AuditLog::query()->where('action', 'report.inventory_exported')->where('user_id', $this->owner->id)->whereNull('branch_id')->exists());
    }

    public function test_only_owner_can_open_stock_pages(): void
    {
        $this->actingAs($this->itcAdmin);
        $this->get(route('owner.stok'))->assertForbidden();
        $this->get(route('owner.stok.part', $this->battery))->assertForbidden();

        auth()->logout();
        $this->get(route('owner.stok'))->assertRedirect(route('login'));
    }
}
