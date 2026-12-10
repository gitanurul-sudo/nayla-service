<?php

namespace Tests\Feature\Purchases;

use App\Modules\Inventory\Enums\StockMovementType;
use App\Modules\Inventory\Models\SparePart;
use App\Modules\Inventory\Models\SparePartCategory;
use App\Modules\Inventory\Models\StockBalance;
use App\Modules\Inventory\Models\StockMovement;
use App\Modules\Purchases\Models\Supplier;
use App\Modules\Purchases\Models\SupplierReturn;
use App\Modules\Users\Models\User;
use App\Support\Audit\AuditLog;
use App\Support\Branches\Branch;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use LogicException;
use Tests\TestCase;

/**
 * Slice 7A — retur ke supplier (§16.9; §16.16 #13; keputusan 1b 2a, 2 Des 2026).
 */
class SupplierReturnTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private SparePart $part;

    private Supplier $supplier;

    protected function setUp(): void
    {
        parent::setUp();

        $this->admin = User::factory()->admin()->create();
        $this->actingAs($this->admin);
        $this->supplier = Supplier::query()->create(['name' => 'Toko Part Jaya']);
        $this->part = SparePart::query()->create([
            'spare_part_category_id' => SparePartCategory::query()->where('name', 'LCD/Layar')->value('id'),
            'name' => 'LCD iPhone 11', 'min_stock' => 1, 'is_active' => true,
        ]);

        // Stok awal 10, lalu 4 ditandai rusak → tersedia 6, rusak 4.
        foreach ([[StockMovementType::StokAwal, 10, null], [StockMovementType::TandaiRusak, 4, 'Bergaris']] as [$type, $qty, $reason]) {
            $this->post(route('admin.sparepart.stok', $this->part), [
                'type' => $type->value, 'quantity' => $qty, 'reason' => $reason, 'submission_token' => (string) Str::uuid(),
            ])->assertSessionHasNoErrors();
        }
        $this->assertBalance(6, 4);
    }

    private function assertBalance(int $available, int $damaged): void
    {
        $balance = StockBalance::query()->where('spare_part_id', $this->part->id)->firstOrFail();
        $this->assertSame([$available, $damaged], [$balance->available, $balance->damaged]);
    }

    private function send(array $extra = []): TestResponse
    {
        return $this->post(route('admin.retur-supplier.store'), $extra + [
            'supplier_id' => $this->supplier->id,
            'spare_part_id' => $this->part->id,
            'source' => 'rusak',
            'quantity' => 3,
            'reason' => 'LCD bergaris dari awal',
            'sent_on' => now('Asia/Jakarta')->toDateString(),
            'submission_token' => (string) Str::uuid(),
        ]);
    }

    private function resolve(SupplierReturn $return, string $result, int $qty, array $extra = []): TestResponse
    {
        return $this->post(route('admin.retur-supplier.hasil', $return), $extra + [
            'result' => $result,
            'quantity' => $qty,
            'resolved_on' => now('Asia/Jakarta')->toDateString(),
            'submission_token' => (string) Str::uuid(),
        ]);
    }

    public function test_damaged_return_split_into_three_results(): void
    {
        $token = (string) Str::uuid();
        $this->send(['submission_token' => $token])->assertSessionHasNoErrors()->assertRedirect();
        $this->send(['submission_token' => $token]);
        $return = SupplierReturn::query()->sole();

        // Barang retur terpisah dari stok tersedia (§16.9).
        $this->assertBalance(6, 1);
        $this->get(route('admin.retur-supplier'))->assertOk()->assertSee('data-pending>3 pcs', false);

        $this->resolve($return, 'tukar', 1)->assertSessionHasNoErrors();
        $this->assertBalance(7, 1);

        $this->resolve($return, 'potong_nota', 1)->assertSessionHasErrors('amount');
        $this->resolve($return, 'potong_nota', 1, ['amount' => 'Rp 450.000'])->assertSessionHasNoErrors();
        $this->assertBalance(7, 1);

        $this->resolve($return, 'ditolak', 1)->assertSessionHasErrors('note');
        $this->resolve($return, 'ditolak', 2, ['note' => 'Bekas jatuh'])->assertSessionHasErrors('quantity');
        $this->resolve($return, 'ditolak', 1, ['note' => 'Bekas jatuh'])->assertSessionHasNoErrors();
        $this->assertBalance(7, 2);

        $this->assertSame(0, $return->fresh()->pendingQuantity());
        $this->get(route('admin.retur-supplier.show', $return))->assertOk()
            ->assertSee('data-return-done', false)->assertSee('Rp 450.000')->assertSee('Bekas jatuh');
        $this->get(route('admin.retur-supplier'))->assertDontSee('data-pending>', false);
        $this->resolve($return, 'tukar', 1)->assertSessionHasErrors('quantity');

        // Potong nota tidak mengubah stok; kirim + tukar + ditolak = 3 mutasi.
        $this->assertSame(3, StockMovement::query()->whereIn('type', [
            StockMovementType::ReturSupplierRusak, StockMovementType::ReturTukar, StockMovementType::ReturDitolakRusak,
        ])->count());
        $this->assertSame(1, AuditLog::query()->where('action', 'supplier_return.sent')->count());
        $this->assertSame(3, AuditLog::query()->where('action', 'supplier_return.resolved')->count());
    }

    public function test_available_stock_return_for_wrong_item_and_rejection_goes_back_to_available(): void
    {
        $this->send(['source' => 'tersedia', 'quantity' => 2, 'reason' => 'Salah tipe'])->assertSessionHasNoErrors();
        $this->assertBalance(4, 4);

        $this->resolve(SupplierReturn::query()->sole(), 'ditolak', 2, ['note' => 'Tidak bisa retur'])->assertSessionHasNoErrors();
        $this->assertBalance(6, 4);
    }

    public function test_cannot_return_more_than_stock_or_without_reason(): void
    {
        $this->send(['quantity' => 5])->assertSessionHasErrors('quantity');
        $this->send(['reason' => ''])->assertSessionHasErrors('reason');
        $this->send(['sent_on' => now('Asia/Jakarta')->addDays(2)->toDateString()])->assertSessionHasErrors('sent_on');
        $this->assertSame(0, SupplierReturn::query()->count());
        $this->assertBalance(6, 4);
    }

    public function test_admin_only_branch_isolated_and_append_only(): void
    {
        $this->send()->assertSessionHasNoErrors();
        $return = SupplierReturn::query()->sole();

        $this->actingAs(User::factory()->teknisi()->create());
        $this->get(route('admin.retur-supplier'))->assertForbidden();

        $serpong = Branch::factory()->create(['code' => 'NS02']);
        $this->actingAs(User::factory()->admin()->forBranch($serpong)->create());
        $this->get(route('admin.retur-supplier.show', $return))->assertNotFound();
        $this->resolve($return, 'tukar', 1)->assertNotFound();

        $this->actingAs($this->admin);
        $this->expectException(LogicException::class);
        $return->delete();
    }
    public function test_several_items_to_different_suppliers_in_one_send(): void
    {
        $other = Supplier::query()->create(['name' => 'Glodok Sparepart']);
        $today = now('Asia/Jakarta')->toDateString();
        $token = (string) Str::uuid();
        $items = [
            ['supplier_id' => $this->supplier->id, 'spare_part_id' => $this->part->id, 'source' => 'rusak', 'quantity' => 2, 'reason' => 'Bergaris'],
            ['supplier_id' => $other->id, 'spare_part_id' => $this->part->id, 'source' => 'tersedia', 'quantity' => 1, 'reason' => 'Salah tipe'],
            ['supplier_id' => '', 'spare_part_id' => '', 'source' => 'rusak', 'quantity' => 1, 'reason' => ''], // baris kosong diabaikan
        ];

        $this->get(route('admin.retur-supplier'))->assertOk()->assertSee('data-add-row', false)->assertSee('items[0][supplier_id]', false);
        $this->post(route('admin.retur-supplier.store'), ['items' => $items, 'sent_on' => $today, 'submission_token' => $token])
            ->assertSessionHasNoErrors()->assertRedirect(route('admin.retur-supplier'))
            ->assertSessionHas('status', fn (string $s) => str_contains($s, '2 barang retur tercatat ke 2 supplier'));

        $this->assertSame([$this->supplier->id, $other->id], SupplierReturn::query()->orderBy('id')->pluck('supplier_id')->all());
        $this->assertBalance(5, 2);

        // Kirim ulang (klik ganda) tidak menggandakan.
        $this->post(route('admin.retur-supplier.store'), ['items' => $items, 'sent_on' => $today, 'submission_token' => $token]);
        $this->assertSame(2, SupplierReturn::query()->count());

        // Satu baris gagal (stok rusak kurang) → tidak ada yang tersimpan.
        $this->post(route('admin.retur-supplier.store'), ['items' => [
            ['supplier_id' => $this->supplier->id, 'spare_part_id' => $this->part->id, 'source' => 'tersedia', 'quantity' => 1, 'reason' => 'A'],
            ['supplier_id' => $this->supplier->id, 'spare_part_id' => $this->part->id, 'source' => 'rusak', 'quantity' => 9, 'reason' => 'B'],
        ], 'sent_on' => $today, 'submission_token' => (string) Str::uuid()])->assertSessionHasErrors('items');
        $this->assertSame(2, SupplierReturn::query()->count());
        $this->assertBalance(5, 2);
    }
}
