<?php

namespace Tests\Feature\Support\Branch;

use App\Modules\Inventory\Models\SparePart;
use App\Modules\Inventory\Models\SparePartCategory;
use App\Modules\Inventory\Models\StockTransferItem;
use App\Modules\Orders\Enums\ServiceStatus;
use App\Modules\Orders\Models\Order;
use App\Modules\Users\Models\User;
use App\Support\Audit\AuditLog;
use App\Support\Branches\Branch;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * Slice 9B (keputusan 4a): `nayla:branch-activate` / `--deactivate` dengan syarat.
 */
class BranchActivationCommandTest extends TestCase
{
    use RefreshDatabase;

    public function test_activation_requires_address_and_active_admin(): void
    {
        $this->artisan('nayla:branch-create', ['code' => 'NS02', 'name' => 'Nayla Serpong'])->assertSuccessful();
        $branch = Branch::query()->where('code', 'NS02')->sole();

        $this->artisan('nayla:branch-activate', ['code' => 'ns02'])
            ->expectsOutputToContain('Alamat toko belum diisi')
            ->expectsOutputToContain('Belum ada akun Admin aktif')
            ->assertFailed();
        $this->assertFalse($branch->fresh()->is_active);

        $this->artisan('nayla:branch-address', ['code' => 'NS02', 'address' => 'Jl. Raya Serpong 12'])->assertSuccessful();
        User::factory()->admin()->forBranch($branch)->create(['is_active' => false]);
        User::factory()->teknisi()->forBranch($branch)->create();
        $this->artisan('nayla:branch-activate', ['code' => 'NS02'])->expectsOutputToContain('Belum ada akun Admin aktif')->assertFailed();

        User::factory()->admin()->forBranch($branch)->create();
        $this->artisan('nayla:branch-activate', ['code' => 'NS02'])->expectsOutputToContain('Cabang NS02 aktif')->assertSuccessful();
        $this->assertTrue($branch->fresh()->is_active);
        $this->artisan('nayla:branch-activate', ['code' => 'NS02'])->expectsOutputToContain('sudah aktif')->assertSuccessful();
        $this->assertSame(1, AuditLog::query()->where('action', 'branch.activated')->where('branch_id', $branch->id)->count());

        $this->get('/')->assertSee('data-branch-picker', false)->assertSee('Nayla Serpong — Jl. Raya Serpong 12');
        $this->artisan('nayla:branch-activate', ['code' => 'NS99'])->expectsOutputToContain('tidak ditemukan')->assertFailed();
    }

    public function test_deactivation_blocked_by_running_orders_and_transfers(): void
    {
        $this->artisan('nayla:branch-activate', ['code' => 'NS01', '--deactivate' => true])
            ->expectsOutputToContain('cabang utama')->assertFailed();

        $branch = Branch::factory()->create(['code' => 'NS02']);
        $admin = User::factory()->admin()->forBranch($branch)->create();

        // Pesanan berjalan di NS02.
        $this->actingAs($admin);
        $order = Order::factory()->create(['order_number' => 'NS02-2612-0001']);
        auth()->logout();
        $this->assertSame($branch->id, (int) $order->branch_id);

        // Transfer stok ITC → NS02 dalam perjalanan.
        $part = SparePart::query()->create([
            'spare_part_category_id' => SparePartCategory::query()->where('name', 'LCD/Layar')->value('id'),
            'name' => 'LCD iPhone 11', 'min_stock' => 1, 'is_active' => true,
        ]);
        $this->actingAs(User::factory()->admin()->create());
        $this->post(route('admin.pembelian.store'), [
            'purchased_on' => now('Asia/Jakarta')->toDateString(),
            'items' => [['spare_part_id' => $part->id, 'quantity' => 2, 'unit_cost' => '450000']],
            'submission_token' => (string) Str::uuid(),
        ])->assertSessionHasNoErrors();
        $this->post(route('admin.transfer-stok.store'), [
            'lines' => [['to_branch_id' => $branch->id, 'spare_part_id' => $part->id, 'quantity' => 1]], 'batch_token' => (string) Str::uuid(),
        ])->assertSessionHasNoErrors();
        auth()->logout();

        $this->artisan('nayla:branch-activate', ['code' => 'NS02', '--deactivate' => true])
            ->expectsOutputToContain('1 pesanan berjalan')
            ->expectsOutputToContain('1 transfer stok dalam perjalanan')
            ->assertFailed();
        $this->assertTrue($branch->fresh()->is_active);

        // Tuntaskan: pesanan dibatalkan, transfer diterima → boleh dinonaktifkan.
        $this->actingAs($admin);
        Order::query()->whereKey($order->id)->sole()->forceFill(['service_status' => ServiceStatus::Dibatalkan])->save();
        $this->post(route('admin.transfer-stok.terima', StockTransferItem::query()->sole()->stock_transfer_id))->assertSessionHasNoErrors();
        auth()->logout();

        $this->artisan('nayla:branch-activate', ['code' => 'NS02', '--deactivate' => true])
            ->expectsOutputToContain('dinonaktifkan')->assertSuccessful();
        $this->assertFalse($branch->fresh()->is_active);
        $this->assertTrue(AuditLog::query()->where('action', 'branch.deactivated')->exists());
    }
}
