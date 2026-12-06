<?php

namespace Tests\Feature\Reports;

use App\Modules\Orders\Models\Order;
use App\Modules\Payments\Models\Payment;
use App\Modules\Reports\Console\MarkUnclosedStoresCommand;
use App\Modules\Reports\Models\StoreClosing;
use App\Modules\Users\Models\User;
use App\Support\Audit\AuditLog;
use App\Support\Branches\Branch;
use App\Support\Branches\StaffBranchScope;
use Carbon\CarbonImmutable;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * Slice 12C — Tutup Toko + laporan harian + lonceng Owner.
 * Keputusan: 1a Admin saja, 2b laci − modal kembalian, 3a selisih wajib catatan,
 * 4a transaksi tetap boleh + tutup ulang beralasan, 5a 23:00 WIB "tidak ditutup", 6a notifikasi.
 */
class StoreClosingTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private User $owner;

    private Branch $serpong;

    private User $serpongAdmin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->serpong = Branch::factory()->create(['code' => 'NS02', 'name' => 'Nayla Service – Serpong']);
        $this->admin = User::factory()->admin()->create();
        $this->serpongAdmin = User::factory()->admin()->forBranch($this->serpong)->create();
        $this->owner = User::factory()->owner()->create();
        $this->travelTo(CarbonImmutable::parse('2026-12-04 19:00', 'Asia/Jakarta'));
        $this->actingAs($this->admin);
    }

    private function pay(int $amount, string $method = 'tunai', string $type = 'pembayaran', string $paidAt = '2026-12-04 10:00'): void
    {
        $order = Order::factory()->create();
        Payment::query()->create([
            'order_id' => $order->id, 'type' => $type, 'method' => $method, 'amount' => $amount,
            'paid_at' => CarbonImmutable::parse($paidAt, 'Asia/Jakarta')->utc(), 'recorded_by' => auth()->id(),
            'submission_token' => (string) Str::uuid(),
        ]);
    }

    private function close(array $data): \Illuminate\Testing\TestResponse
    {
        return $this->from(route('admin.tutup-toko'))->post(route('admin.tutup-toko.store'), $data);
    }

    private function closings(): \Illuminate\Database\Eloquent\Collection
    {
        return StoreClosing::query()->withoutGlobalScope(StaffBranchScope::class)->orderBy('id')->get();
    }

    public function test_admin_closes_with_drawer_count_and_owner_is_notified(): void
    {
        $this->pay(150000);
        $this->pay(50000, 'tunai', 'refund');
        $this->pay(300000, 'transfer');
        $this->pay(99000, 'tunai', 'pembayaran', '2026-12-03 15:00'); // kemarin: tidak dihitung

        $this->get(route('admin.dashboard'))->assertSee('data-nav-closing', false);
        $this->get(route('admin.tutup-toko'))->assertOk()
            ->assertSee('data-expected-cash="100000"', false)
            ->assertSee('Rp 300.000');

        // Laci Rp 300.000 − modal Rp 200.000 = Rp 100.000 → cocok, catatan tidak wajib.
        $this->close(['drawer_total' => 'Rp 300.000', 'opening_float' => '200.000'])
            ->assertRedirect(route('admin.tutup-toko'))->assertSessionHas('status', fn (string $s) => str_contains($s, 'Kas cocok'));

        $closing = $this->closings()->sole();
        $this->assertSame([StoreClosing::CLOSED, 1, 300000, 200000, 100000, 0, 1], [
            $closing->status, $closing->version, $closing->drawer_total, $closing->opening_float, $closing->expected_cash, $closing->difference, (int) $closing->branch_id,
        ]);
        $this->assertSame(4, $closing->summary['received']); // tiap pembayaran uji = 1 pesanan baru hari ini
        $this->assertSame(300000, $closing->summary['payments']['transfer']['in']);
        $this->assertTrue(AuditLog::query()->where('action', 'store.closed')->exists());

        $notification = $this->owner->notifications()->sole();
        $this->assertSame('ditutup', $notification->data['kind']);
        $this->assertSame('Cabang ITC ditutup 04/12/2026 · kas cocok.', $notification->data['message']);
        $this->assertSame(0, $this->admin->notifications()->count());
    }

    public function test_difference_needs_note_and_reclose_needs_reason_keeping_versions(): void
    {
        $this->pay(100000);

        $this->close(['drawer_total' => '290000', 'opening_float' => '200000'])->assertSessionHasErrors('note');
        $this->close(['drawer_total' => '100000', 'opening_float' => '200000'])->assertSessionHasErrors('opening_float');
        $this->assertCount(0, $this->closings());

        $this->close(['drawer_total' => '290000', 'opening_float' => '200000', 'note' => 'Kembalian salah Rp 10rb'])->assertSessionHasNoErrors();
        $this->assertSame(-10000, $this->closings()->sole()->difference);
        $this->assertSame('selisih', $this->owner->notifications()->sole()->data['kind']);
        $this->assertStringContainsString('selisih kas −Rp 10.000', $this->owner->notifications()->sole()->data['message']);

        // Transaksi tetap bisa dicatat sesudah tutup; ditandai di halaman Admin & Owner (4a).
        $this->travelTo(CarbonImmutable::parse('2026-12-04 20:00', 'Asia/Jakarta'));
        $this->pay(50000, 'tunai', 'pembayaran', '2026-12-04 19:55');
        $this->get(route('admin.tutup-toko'))->assertSee('Ada 1 transaksi dicatat setelah tutup');

        $this->close(['drawer_total' => '350000', 'opening_float' => '200000'])->assertSessionHasErrors('reason');
        $this->close(['drawer_total' => '350000', 'opening_float' => '200000', 'reason' => 'Ada pelanggan bayar setelah tutup'])->assertSessionHasNoErrors();

        $versions = $this->closings();
        $this->assertSame([1, 2], $versions->pluck('version')->all());
        $this->assertSame([-10000, 0], $versions->pluck('difference')->all());
        $this->assertSame('Ada pelanggan bayar setelah tutup', $versions[1]->reason);
        $this->assertTrue(AuditLog::query()->where('action', 'store.reclosed')->exists());
        $this->get(route('admin.tutup-toko'))->assertSee('data-closing-version="2"', false)->assertSee('data-closing-version="1"', false);
    }

    public function test_owner_daily_report_and_23_00_auto_mark(): void
    {
        $this->pay(120000);
        $this->close(['drawer_total' => '320000', 'opening_float' => '200000']);
        $this->actingAs($this->serpongAdmin);
        $this->pay(80000, 'qris');

        $this->actingAs($this->owner);
        $this->get(route('owner.laporan-harian'))->assertOk()
            ->assertSee('data-daily-store="NS01" data-state="ditutup"', false)
            ->assertSee('data-daily-store="NS02" data-state="belum"', false)
            ->assertSee('data-bell-count', false)
            ->assertSee('Rp 200.000'); // uang masuk bersih gabungan

        // 23:00 WIB: NS02 belum ditutup → dicatat "Tidak ditutup"; NS01 tidak disentuh. Aman diulang.
        $this->travelTo(CarbonImmutable::parse('2026-12-04 23:00', 'Asia/Jakarta'));
        auth()->guard('web')->logout(); // scheduler berjalan tanpa sesi login
        $this->artisan(MarkUnclosedStoresCommand::class)->expectsOutputToContain('1 toko ditandai')->assertSuccessful();
        $this->artisan(MarkUnclosedStoresCommand::class)->expectsOutputToContain('0 toko ditandai')->assertSuccessful();
        $this->actingAs($this->owner);

        $notClosed = $this->closings()->firstWhere('branch_id', $this->serpong->id);
        $this->assertSame([StoreClosing::NOT_CLOSED, null, 0], [$notClosed->status, $notClosed->drawer_total, $notClosed->expected_cash]);
        $this->assertSame(80000, $notClosed->summary['payments']['qris']['in']);
        $this->assertSame(2, $this->closings()->count());

        $this->get(route('owner.laporan-harian'))->assertSee('data-daily-store="NS02" data-state="tidak_ditutup"', false);
        // Hari lain tanpa catatan = tidak ditutup; tanggal masa depan dibatasi hari ini.
        $this->get(route('owner.laporan-harian', ['tanggal' => '2026-12-01']))->assertSee('data-state="tidak_ditutup"', false)->assertSee('1 Desember 2026');
        $this->get(route('owner.laporan-harian', ['tanggal' => '2027-01-01']))->assertSee('4 Desember 2026');

        // Lonceng: 2 notifikasi; dibuka = dibaca.
        $this->assertSame(2, $this->owner->unreadNotifications()->count());
        $this->get(route('owner.notifikasi'))->assertOk()
            ->assertSee('data-notification="tidak_ditutup"', false)->assertSee('Serpong tidak ditutup pada 04/12/2026.');
        $this->assertSame(0, $this->owner->fresh()->unreadNotifications()->count());
        $this->get(route('owner.laporan-harian'))->assertDontSee('data-bell-count', false);
    }

    public function test_access_and_schedule(): void
    {
        $this->actingAs(User::factory()->teknisi()->create());
        $this->get(route('admin.tutup-toko'))->assertForbidden();
        $this->post(route('admin.tutup-toko.store'), ['drawer_total' => 1, 'opening_float' => 0])->assertForbidden();

        $this->actingAs($this->owner);
        $this->get(route('admin.tutup-toko'))->assertForbidden();
        $this->post(route('owner.notifikasi.baca'))->assertRedirect(route('owner.notifikasi'));
        $this->actingAs($this->admin);
        $this->get(route('owner.laporan-harian'))->assertForbidden();

        $event = collect(app(Schedule::class)->events())
            ->first(fn ($e) => str_contains((string) $e->command, 'nayla:mark-unclosed-stores'));
        $this->assertNotNull($event);
        $this->assertSame(['0 23 * * *', 'Asia/Jakarta'], [$event->expression, $event->timezone]);
    }
}
