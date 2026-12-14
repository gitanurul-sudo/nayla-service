<?php

namespace Tests\Feature\Owner;

use App\Modules\Inventory\Models\SparePart;
use App\Modules\Inventory\Models\SparePartCategory;
use App\Modules\Inventory\Models\StockBalance;
use App\Modules\Purchases\Models\Purchase;
use App\Modules\Users\Models\User;
use App\Support\Branches\Branch;
use App\Support\Branches\StaffBranchScope;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * CR-UJI-32 — Owner mencatat barang datang sekali lalu membaginya ke toko dengan + / −. Tiap toko
 * mendapat catatan Stok Masuk sendiri; sisa yang belum dibagi ditolak.
 */
class OwnerSplitStockInTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    private Branch $itc;

    private Branch $serpong;

    private Branch $cisauk;

    private SparePart $lcd;

    private SparePart $battery;

    protected function setUp(): void
    {
        parent::setUp();
        $this->itc = Branch::query()->where('code', 'NS01')->firstOrFail();
        $this->serpong = Branch::factory()->create(['code' => 'NS02', 'name' => 'Nayla Service – Serpong']);
        $this->cisauk = Branch::factory()->create(['code' => 'NS03', 'name' => 'Nayla Service – Cisauk']);
        $this->owner = User::factory()->owner()->create();
        $category = fn (string $name) => SparePartCategory::query()->where('name', $name)->value('id');
        $this->lcd = SparePart::query()->create(['spare_part_category_id' => $category('LCD/Layar'), 'name' => 'LCD iPhone 11 · OG', 'variant' => 'OG', 'is_active' => true, 'cost_price' => 300000]);
        $this->battery = SparePart::query()->create(['spare_part_category_id' => $category('Baterai'), 'name' => 'Baterai Samsung A15', 'is_active' => true]);
    }

    private function available(Branch $branch, SparePart $part): ?int
    {
        return StockBalance::query()->withoutGlobalScope(StaffBranchScope::class)
            ->where('branch_id', $branch->id)->where('spare_part_id', $part->id)->value('available');
    }

    /** @param array<int, int> $lcdSplit */
    private function payload(array $lcdSplit, string $token): array
    {
        return [
            'submission_token' => $token,
            'supplier_invoice' => 'INV-77',
            'purchased_on' => now(config('orders.number_timezone'))->toDateString(),
            'items' => [
                ['spare_part_id' => $this->lcd->id, 'quantity' => 10, 'unit_cost' => 'Rp 350.000', 'split' => $lcdSplit],
                ['spare_part_id' => $this->battery->id, 'quantity' => 2, 'unit_cost' => '90000', 'split' => [$this->serpong->id => 2]],
            ],
        ];
    }

    public function test_owner_splits_incoming_stock_over_the_stores(): void
    {
        $this->actingAs($this->owner);
        $this->get(route('owner.bagi-stok'))->assertOk()
            ->assertSee('Stok Masuk &amp; Bagi ke Toko', false)
            ->assertSee('"name":"Serpong"', false)->assertSee('"name":"Cisauk"', false);

        $token = (string) Str::uuid();
        $payload = $this->payload([$this->itc->id => 3, $this->cisauk->id => 3, $this->serpong->id => 4], $token);
        $this->post(route('owner.bagi-stok.store'), $payload)
            ->assertRedirect(route('owner.bagi-stok'))
            ->assertSessionHas('status', 'Stok masuk tersimpan dan sudah dibagi: NS01 3 pcs, NS02 6 pcs, NS03 3 pcs. Modal di katalog ikut diperbarui.');

        $this->assertSame([3, 4, 3], [$this->available($this->itc, $this->lcd), $this->available($this->serpong, $this->lcd), $this->available($this->cisauk, $this->lcd)]);
        $this->assertSame([null, 2], [$this->available($this->itc, $this->battery), $this->available($this->serpong, $this->battery)]);
        $this->assertSame(350000, $this->lcd->refresh()->cost_price);

        $purchases = Purchase::query()->withoutGlobalScope(StaffBranchScope::class)->with('items')->orderBy('branch_id')->get();
        $this->assertSame([$this->itc->id, $this->serpong->id, $this->cisauk->id], $purchases->pluck('branch_id')->map(fn ($id) => (int) $id)->all());
        $this->assertSame([1, 2, 1], $purchases->map(fn (Purchase $p) => $p->items->count())->all());
        $this->assertSame(['INV-77'], $purchases->pluck('supplier_invoice')->unique()->values()->all());
        $this->assertSame([1050000, 1580000, 1050000], $purchases->pluck('total')->map(fn ($t) => (int) $t)->all());

        // Klik ganda: tidak ada stok dobel.
        $this->post(route('owner.bagi-stok.store'), $payload)->assertRedirect();
        $this->assertSame(3, Purchase::query()->withoutGlobalScope(StaffBranchScope::class)->count());
        $this->assertSame(3, $this->available($this->itc, $this->lcd));
    }

    public function test_leftover_or_too_many_is_refused_and_nothing_is_saved(): void
    {
        $this->actingAs($this->owner);

        $this->post(route('owner.bagi-stok.store'), $this->payload([$this->itc->id => 3, $this->cisauk->id => 3], (string) Str::uuid()))
            ->assertSessionHasErrors(['items.0.split' => 'Masih ada barang yang belum dibagi ke toko (sisa 4).']);
        $this->post(route('owner.bagi-stok.store'), $this->payload([$this->itc->id => 8, $this->cisauk->id => 3], (string) Str::uuid()))
            ->assertSessionHasErrors(['items.0.split' => 'Jumlah yang dibagi lebih banyak dari barang yang datang.']);

        $this->assertSame(0, Purchase::query()->withoutGlobalScope(StaffBranchScope::class)->count());
        $this->assertNull($this->available($this->itc, $this->lcd));
    }

    public function test_inactive_store_is_refused_and_only_the_owner_has_access(): void
    {
        $this->cisauk->forceFill(['is_active' => false])->save();
        $this->actingAs($this->owner);
        $this->post(route('owner.bagi-stok.store'), $this->payload([$this->itc->id => 7, $this->cisauk->id => 3], (string) Str::uuid()))
            ->assertSessionHasErrors(['items' => 'Ada toko yang tidak aktif atau tidak ditemukan.']);
        $this->assertSame(0, Purchase::query()->withoutGlobalScope(StaffBranchScope::class)->count());
        $this->get(route('owner.bagi-stok'))->assertOk()->assertDontSee('"name":"Cisauk"', false);

        $this->actingAs(User::factory()->admin()->create());
        $this->get(route('owner.bagi-stok'))->assertForbidden();
        $this->post(route('owner.bagi-stok.store'), [])->assertForbidden();
    }
}
