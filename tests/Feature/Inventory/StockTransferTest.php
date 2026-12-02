<?php

namespace Tests\Feature\Inventory;

use App\Modules\Inventory\Enums\TransferStatus;
use App\Modules\Inventory\Models\SparePart;
use App\Modules\Inventory\Models\SparePartCategory;
use App\Modules\Inventory\Models\StockBalance;
use App\Modules\Inventory\Models\StockTransfer;
use App\Modules\Users\Models\User;
use App\Support\Audit\AuditLog;
use App\Support\Branches\Branch;
use App\Support\Branches\StaffBranchScope;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use LogicException;
use Tests\TestCase;

/**
 * Slice 9A — transfer stok antar cabang (OD-06: kirim → dalam perjalanan → terima / batal; "Bagi stok";
 * keputusan 2a: harga modal ikut barang).
 */
class StockTransferTest extends TestCase
{
    use RefreshDatabase;

    private User $itc;

    private User $serpong;

    private User $cisauk;

    private Branch $ns02;

    private Branch $ns03;

    private SparePart $lcd;

    protected function setUp(): void
    {
        parent::setUp();
        $this->ns02 = Branch::factory()->create(['code' => 'NS02', 'name' => 'Nayla Serpong']);
        $this->ns03 = Branch::factory()->create(['code' => 'NS03', 'name' => 'Nayla Cisauk']);
        $this->itc = User::factory()->admin()->create();
        $this->serpong = User::factory()->admin()->forBranch($this->ns02)->create();
        $this->cisauk = User::factory()->admin()->forBranch($this->ns03)->create();

        $this->lcd = SparePart::query()->create([
            'spare_part_category_id' => SparePartCategory::query()->where('name', 'LCD/Layar')->value('id'),
            'name' => 'LCD iPhone 11', 'min_stock' => 1, 'is_active' => true,
        ]);

        $this->actingAs($this->itc);
        $this->post(route('admin.pembelian.store'), [
            'purchased_on' => now('Asia/Jakarta')->toDateString(),
            'items' => [['spare_part_id' => $this->lcd->id, 'quantity' => 5, 'unit_cost' => '450000']],
            'submission_token' => (string) Str::uuid(),
        ])->assertSessionHasNoErrors();
    }

    private function balance(Branch|int $branch): ?StockBalance
    {
        return StockBalance::query()->withoutGlobalScope(StaffBranchScope::class)
            ->where('branch_id', $branch instanceof Branch ? $branch->id : $branch)->where('spare_part_id', $this->lcd->id)->first();
    }

    private function send(array $lines, ?string $token = null): TestResponse
    {
        return $this->post(route('admin.transfer-stok.store'), [
            'lines' => $lines, 'note' => 'Kurir Pak Budi', 'batch_token' => $token ?? (string) Str::uuid(),
        ]);
    }

    private function transferTo(Branch $branch): StockTransfer
    {
        return StockTransfer::query()->where('to_branch_id', $branch->id)->sole();
    }

    public function test_split_send_receive_with_cost_and_double_click_safe(): void
    {
        $this->get(route('admin.transfer-stok'))->assertOk()->assertSee('data-transfer-form', false);

        $token = (string) Str::uuid();
        $lines = [
            ['to_branch_id' => $this->ns02->id, 'spare_part_id' => $this->lcd->id, 'quantity' => 2],
            ['to_branch_id' => $this->ns03->id, 'spare_part_id' => $this->lcd->id, 'quantity' => 1],
            ['to_branch_id' => '', 'spare_part_id' => '', 'quantity' => ''],
        ];
        $this->send($lines, $token)->assertSessionHasNoErrors();
        $this->send($lines, $token)->assertSessionHasNoErrors(); // klik ganda

        $this->assertSame(2, StockTransfer::query()->count());
        $this->assertSame(2, $this->balance(1)->available);   // 5 − 2 − 1
        $this->get(route('admin.transfer-stok'))->assertSee('data-outgoing="'.$this->transferTo($this->ns02)->id.'"', false);

        // Penerima melihat kiriman masuk lalu Terima; harga modal ikut barang (2a).
        $this->actingAs($this->serpong);
        $toSerpong = $this->transferTo($this->ns02);
        $this->get(route('admin.transfer-stok'))->assertSee('data-incoming="'.$toSerpong->id.'"', false)
            ->assertDontSee('data-incoming="'.$this->transferTo($this->ns03)->id.'"', false);
        $this->post(route('admin.transfer-stok.terima', $toSerpong->id))->assertSessionHasNoErrors();

        $this->assertSame(2, $this->balance($this->ns02)->available);
        $this->assertSame(450000, $this->balance($this->ns02)->last_cost);
        $this->assertSame(TransferStatus::Diterima, $toSerpong->fresh()->status);

        // Terima dua kali ditolak; penerima tidak bisa membatalkan kiriman milik pengirim.
        $this->post(route('admin.transfer-stok.terima', $toSerpong->id))->assertSessionHasErrors('transfer');
        $this->post(route('admin.transfer-stok.batal', $toSerpong->id), ['cancel_reason' => 'x'])->assertNotFound();
        $this->assertSame(2, $this->balance($this->ns02)->available);

        $this->assertSame(['stock_transfer.sent', 'stock_transfer.sent', 'stock_transfer.received'],
            AuditLog::query()->where('action', 'like', 'stock_transfer.%')->orderBy('id')->pluck('action')->all());

        $this->expectException(LogicException::class);
        $toSerpong->fresh()->forceFill(['status' => TransferStatus::DalamPerjalanan])->save();
    }

    /** Transfer tanpa scope cabang otomatis → semua baca wajib lewat TransferBoard (dibatasi cabang staf). */
    public function test_transfers_are_only_queried_through_transfer_board(): void
    {
        $offenders = [];
        foreach (new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator(app_path(), \FilesystemIterator::SKIP_DOTS)) as $file) {
            $path = str_replace('\\', '/', $file->getPathname());
            if (str_ends_with($path, '.php') && ! str_ends_with($path, 'Inventory/Queries/TransferBoard.php')
                && preg_match('/StockTransfer(Item)?::(query|where|find|all|first|with)\b/', (string) file_get_contents($path))) {
                $offenders[] = $path;
            }
        }

        $this->assertSame([], $offenders);
    }

    public function test_sender_cancels_before_receipt_and_rules_are_enforced(): void
    {
        $this->send([['to_branch_id' => $this->ns03->id, 'spare_part_id' => $this->lcd->id, 'quantity' => 3]])->assertSessionHasNoErrors();
        $transfer = $this->transferTo($this->ns03);

        // Pengirim tidak bisa "menerima" kiriman sendiri.
        $this->post(route('admin.transfer-stok.terima', $transfer->id))->assertNotFound();
        $this->post(route('admin.transfer-stok.batal', $transfer->id), ['cancel_reason' => ''])->assertSessionHasErrors('cancel_reason');
        $this->post(route('admin.transfer-stok.batal', $transfer->id), ['cancel_reason' => 'Salah cabang'])->assertSessionHasNoErrors();
        $this->assertSame(5, $this->balance(1)->available);
        $this->assertSame(TransferStatus::Dibatalkan, $transfer->fresh()->status);

        $this->actingAs($this->cisauk);
        $this->post(route('admin.transfer-stok.terima', $transfer->id))->assertSessionHasErrors('transfer');
        $this->assertNull($this->balance($this->ns03));

        // Aturan kirim: stok cukup, tujuan aktif & bukan cabang sendiri, baris lengkap.
        $this->actingAs($this->itc);
        $this->send([['to_branch_id' => $this->ns02->id, 'spare_part_id' => $this->lcd->id, 'quantity' => 6]])->assertSessionHasErrors('quantity');
        $this->send([['to_branch_id' => 1, 'spare_part_id' => $this->lcd->id, 'quantity' => 1]])->assertSessionHasErrors('lines');
        $inactive = Branch::factory()->inactive()->create();
        $this->send([['to_branch_id' => $inactive->id, 'spare_part_id' => $this->lcd->id, 'quantity' => 1]])->assertSessionHasErrors('lines');
        $this->send([['to_branch_id' => $this->ns02->id, 'spare_part_id' => $this->lcd->id, 'quantity' => '']])->assertSessionHasErrors('lines');
        $this->assertSame(5, $this->balance(1)->available);
        $this->assertSame(1, StockTransfer::query()->count());

        $this->actingAs(User::factory()->teknisi()->create());
        $this->get(route('admin.transfer-stok'))->assertForbidden();
    }
}
