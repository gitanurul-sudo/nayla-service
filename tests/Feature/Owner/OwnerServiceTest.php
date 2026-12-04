<?php

namespace Tests\Feature\Owner;

use App\Modules\Orders\Enums\ServiceStatus;
use App\Modules\Orders\Models\Order;
use App\Modules\Users\Models\User;
use App\Support\Branches\Branch;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * Slice 12B — laporan service per cabang untuk Owner (1a) dan pesanan macet di dashboard Owner + Admin
 * cabang (2a): > 7 hari tanpa perubahan status, siap diambil > 30 hari (3a, angka tetap).
 */
class OwnerServiceTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    private User $itcAdmin;

    private User $serpongAdmin;

    private Branch $serpong;

    /** @var array<string, Order> */
    private array $orders = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->serpong = Branch::factory()->create(['code' => 'NS02', 'name' => 'Nayla Service – Serpong']);
        $this->owner = User::factory()->owner()->create();
        $this->itcAdmin = User::factory()->admin()->create();
        $this->serpongAdmin = User::factory()->admin()->forBranch($this->serpong)->create();

        $this->actingAs($this->itcAdmin);
        // [status, dibuat N hari lalu, perubahan status terakhir N hari lalu (null = tanpa riwayat)]
        $this->order('NS01-IDLE', ServiceStatus::DalamPerbaikan, 20, 10);       // macet: 10 hari tanpa update
        $this->order('NS01-FRESH', ServiceStatus::DalamPerbaikan, 20, 2);       // aman
        $this->order('NS01-UNCLAIMED', ServiceStatus::SiapDiambil, 50, 40);     // macet: belum diambil 40 hari
        $this->order('NS01-READY', ServiceStatus::SiapDiambil, 25, 20);         // aman (< 30 hari)
        $this->order('NS01-DONE', ServiceStatus::Selesai, 70, 60);              // final, tidak dihitung
        $this->order('NS01-NEW', ServiceStatus::BaruDicatat, 9, null);          // macet: tanpa riwayat, 9 hari

        $this->actingAs($this->serpongAdmin);
        $this->order('NS02-IDLE', ServiceStatus::DalamPemeriksaan, 8, null);    // macet di Serpong
        auth()->logout();
    }

    private function order(string $number, ServiceStatus $status, int $createdDaysAgo, ?int $changedDaysAgo): void
    {
        $order = Order::factory()->create(['order_number' => $number]);
        DB::table('orders')->where('id', $order->id)->update([
            'service_status' => $status->value,
            'created_at' => now()->subDays($createdDaysAgo),
        ]);
        if ($changedDaysAgo !== null) {
            DB::table('order_status_histories')->insert([
                'order_id' => $order->id, 'from_status' => ServiceStatus::BaruDicatat->value, 'to_status' => $status->value,
                'changed_by' => auth()->id(), 'created_at' => now()->subDays($changedDaysAgo),
            ]);
        }
        $this->orders[$number] = $order;
    }

    private function range(): array
    {
        return ['periode' => 'rentang', 'dari' => now('Asia/Jakarta')->subDays(90)->toDateString(), 'sampai' => now('Asia/Jakarta')->toDateString()];
    }

    public function test_owner_sees_service_report_and_stuck_orders_per_branch(): void
    {
        $this->actingAs($this->owner);

        $response = $this->get(route('owner.layanan', $this->range()))->assertOk();
        $html = $response->getContent();
        // Toko default = cabang aktif pertama (NS01); jumlah macet tiap toko di kartu pilihan toko.
        $this->assertMatchesRegularExpression('/data-service-branch="NS01".*?3 macet/s', $html);
        $this->assertMatchesRegularExpression('/data-service-branch="NS02".*?1 macet/s', $html);

        foreach (['NS01-IDLE', 'NS01-UNCLAIMED', 'NS01-NEW'] as $stuck) {
            $response->assertSee('data-stuck-order="'.$stuck.'"', false);
        }
        foreach (['NS01-FRESH', 'NS01-READY', 'NS01-DONE', 'NS02-IDLE'] as $notStuck) {
            $response->assertDontSee('data-stuck-order="'.$notStuck.'"', false);
        }
        $response->assertSee('Belum diambil pelanggan')->assertSee('40 hari');

        // Daftar pesanan NS01 saja (6), filter status dan cari.
        $response->assertSee('data-order="NS01-DONE"', false)->assertDontSee('data-order="NS02-IDLE"', false)->assertSee('6 pesanan');
        $this->get(route('owner.layanan', ['status' => 'siap_diambil'] + $this->range()))
            ->assertSee('data-order="NS01-READY"', false)->assertDontSee('data-order="NS01-FRESH"', false);
        $this->get(route('owner.layanan', ['q' => 'NS01-NEW'] + $this->range()))
            ->assertSee('data-order="NS01-NEW"', false)->assertDontSee('data-order="NS01-IDLE"', false);

        // Periode 7 hari: pesanan lama tidak ikut di daftar, tapi panel macet tetap tampil.
        $this->get(route('owner.layanan', ['periode' => '7_hari']))
            ->assertDontSee('data-order="NS01-IDLE"', false)
            ->assertSee('data-stuck-order="NS01-IDLE"', false);

        // Pilih toko Serpong.
        $this->get(route('owner.layanan', ['cabang' => 'NS02'] + $this->range()))
            ->assertSee('data-order="NS02-IDLE"', false)->assertSee('data-stuck-order="NS02-IDLE"', false)
            ->assertDontSee('data-order="NS01-IDLE"', false);

        $this->get(route('owner.layanan', ['status' => 'ngawur']))->assertSessionHasErrors('status');
    }

    public function test_owner_opens_nota_only_through_its_own_branch(): void
    {
        $this->actingAs($this->owner);
        $order = $this->orders['NS01-UNCLAIMED'];

        $this->get(route('owner.layanan.nota', ['branch' => 'NS01', 'order' => $order->id]))->assertOk()
            ->assertSee('NS01-UNCLAIMED')
            ->assertSee('<strong data-order-status>Siap Diambil</strong>', false)
            ->assertSee('Belum ditentukan')
            ->assertDontSee('data-device-secret', false);

        // Pesanan ITC tidak bisa dibuka lewat jalur Serpong (scope cabang tetap berlaku).
        $this->get(route('owner.layanan.nota', ['branch' => 'NS02', 'order' => $order->id]))->assertNotFound();
        $this->get('/owner/layanan/NS99/'.$order->id)->assertNotFound();
    }

    public function test_stuck_orders_show_on_owner_and_branch_admin_dashboards(): void
    {
        $this->actingAs($this->owner);
        $this->get(route('owner.dashboard'))->assertOk()
            ->assertSee('3 pesanan macet')->assertSee('1 pesanan macet');

        // Admin ITC: hanya pesanan macet cabangnya.
        $this->actingAs($this->itcAdmin);
        $admin = $this->get(route('admin.dashboard'))->assertOk();
        $admin->assertSee('data-stuck-panel', false)
            ->assertSee('data-stuck-order="NS01-IDLE"', false)
            ->assertSee('data-stuck-order="NS01-NEW"', false)
            ->assertDontSee('data-stuck-order="NS02-IDLE"', false)
            ->assertDontSee('data-stuck-order="NS01-FRESH"', false);

        $this->actingAs($this->serpongAdmin);
        $this->get(route('admin.dashboard'))->assertOk()
            ->assertSee('data-stuck-order="NS02-IDLE"', false)
            ->assertDontSee('data-stuck-order="NS01-IDLE"', false);

        // Tanpa pesanan macet, panel tidak tampil.
        DB::table('order_status_histories')->insert([
            'order_id' => $this->orders['NS02-IDLE']->id, 'to_status' => ServiceStatus::DalamPemeriksaan->value,
            'changed_by' => $this->serpongAdmin->id, 'created_at' => now(),
        ]);
        $this->get(route('admin.dashboard'))->assertOk()->assertDontSee('data-stuck-panel', false);
    }

    public function test_only_owner_can_open_service_report(): void
    {
        $this->actingAs($this->itcAdmin);
        $this->get(route('owner.layanan'))->assertForbidden();
        $this->get(route('owner.layanan.nota', ['branch' => 'NS01', 'order' => $this->orders['NS01-IDLE']->id]))->assertForbidden();
    }
}
