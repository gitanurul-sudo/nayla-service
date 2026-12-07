<?php

namespace Tests\Feature\Reports;

use App\Modules\Diagnosis\Enums\QuoteStatus;
use App\Modules\Orders\Enums\ServiceStatus;
use App\Modules\Orders\Models\Order;
use App\Modules\Orders\Models\ServiceCategory;
use App\Modules\Orders\Queries\ActiveServiceCategories;
use App\Modules\Users\Models\User;
use App\Support\Branches\Branch;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * Kategori layanan dipakai (keputusan 2026-12-07: 1a 2a 3a 4a): filter daftar pesanan admin & owner,
 * rekap per kategori (masuk, selesai, omzet, laba kotor) di Laporan admin dan Laporan Service owner.
 */
class ServiceCategoryReportTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private ServiceCategory $lcd;

    private ServiceCategory $battery;

    private ServiceCategory $old;

    protected function setUp(): void
    {
        parent::setUp();
        $this->admin = User::factory()->admin()->create();
        $this->lcd = ServiceCategory::factory()->create(['name' => 'Ganti LCD']);
        $this->battery = ServiceCategory::factory()->create(['name' => 'Ganti Baterai']);
        $this->old = ServiceCategory::factory()->inactive()->create(['name' => 'Flash Lama']);
        $this->actingAs($this->admin);
    }

    /** Pesanan cabang admin; bila $revenue diisi → Selesai hari ini dengan penawaran disetujui. */
    private function order(string $number, ?ServiceCategory $category, ?int $revenue = null): Order
    {
        $order = Order::factory()->create(['order_number' => $number, 'service_category_id' => $category?->id]);

        if ($revenue !== null) {
            DB::table('orders')->where('id', $order->id)->update(['service_status' => ServiceStatus::Selesai->value]);
            DB::table('order_status_histories')->insert([
                'order_id' => $order->id, 'from_status' => ServiceStatus::SiapDiambil->value, 'to_status' => ServiceStatus::Selesai->value,
                'changed_by' => $this->admin->id, 'created_at' => now(),
            ]);
            // Hanya total penawaran disetujui yang dibaca laporan; versi diagnosis tidak relevan di sini.
            Schema::withoutForeignKeyConstraints(fn () => DB::table('quotes')->insert([
                'order_id' => $order->id, 'diagnosis_version_id' => 0, 'version_number' => 1, 'status' => QuoteStatus::Disetujui->value,
                'total' => $revenue, 'duration' => '1 jam', 'items' => '[]', 'sent_by' => $this->admin->id, 'sent_at' => now(),
                'submission_token' => (string) Str::uuid(), 'created_at' => now(), 'updated_at' => now(),
            ]));
        }

        return $order;
    }

    public function test_admin_order_list_filters_by_category_including_inactive_and_none(): void
    {
        $this->order('NS01-LCD', $this->lcd);
        $this->order('NS01-BAT', $this->battery);
        $this->order('NS01-OLD', $this->old);
        $this->order('NS01-NONE', null);

        $all = $this->get(route('admin.pesanan'))->assertOk();
        $all->assertSee('Flash Lama (nonaktif)');

        $this->get(route('admin.pesanan', ['kategori' => $this->lcd->id]))->assertOk()
            ->assertSee('NS01-LCD')->assertDontSee('NS01-BAT')->assertDontSee('NS01-NONE');
        $this->get(route('admin.pesanan', ['kategori' => $this->old->id]))->assertOk()
            ->assertSee('NS01-OLD')->assertDontSee('NS01-LCD');
        $this->get(route('admin.pesanan', ['kategori' => 'tanpa']))->assertOk()
            ->assertSee('NS01-NONE')->assertDontSee('NS01-LCD');
        // Nilai tidak dikenal diabaikan → semua pesanan.
        $this->get(route('admin.pesanan', ['kategori' => '99999']))->assertOk()
            ->assertSee('NS01-LCD')->assertSee('NS01-NONE');
    }

    public function test_admin_report_breaks_down_by_category_and_totals_match_summary(): void
    {
        $this->order('NS01-L1', $this->lcd, 850000);
        $this->order('NS01-L2', $this->lcd, 650000);
        $this->order('NS01-L3', $this->lcd);            // masuk, belum selesai
        $this->order('NS01-B1', $this->battery, 300000);
        $this->order('NS01-N1', null, 100000);

        $response = $this->get(route('admin.laporan'))->assertOk();
        $rows = collect($response->viewData('byCategory'))->keyBy(fn (array $line) => $line['id'] ?? 'tanpa');

        $this->assertSame(['received' => 3, 'completed' => 2, 'revenue' => 1500000], array_intersect_key($rows[$this->lcd->id], array_flip(['received', 'completed', 'revenue'])));
        $this->assertSame(1, $rows[$this->battery->id]['completed']);
        $this->assertSame(100000, $rows['tanpa']['revenue']);
        // Kategori tanpa aktivitas tidak tampil; "Tanpa kategori" paling bawah; urut omzet terbesar.
        $this->assertArrayNotHasKey($this->old->id, $rows->all());
        $this->assertSame([$this->lcd->id, $this->battery->id, null], array_column($response->viewData('byCategory'), 'id'));
        $this->assertSame($response->viewData('summary')['revenue'], array_sum(array_column($response->viewData('byCategory'), 'revenue')));
        $response->assertSee('data-category-breakdown', false)->assertSee('Rp 1.500.000');

        $csv = $this->get(route('admin.laporan.ekspor'))->assertOk()->streamedContent();
        $this->assertStringContainsString(';Kategori;', $csv);
        $this->assertStringContainsString('"Ganti LCD"', $csv);
    }

    public function test_intake_requires_category_only_when_active_categories_exist(): void
    {
        $form = ['wa' => '081234567890', 'baru' => 1];
        $this->get(route('admin.pesanan.create', $form))->assertOk()->assertSee('— Pilih kategori —');

        ServiceCategory::query()->update(['is_active' => false]);
        ActiveServiceCategories::forget();
        $this->get(route('admin.pesanan.create', $form))->assertOk()
            ->assertSee('name="initial_need"', false)->assertDontSee('name="service_category_id"', false);
    }

    public function test_owner_service_report_filters_and_breaks_down_per_selected_store(): void
    {
        $this->order('NS01-L1', $this->lcd, 850000);
        $this->order('NS01-N1', null);

        $serpong = Branch::factory()->create(['code' => 'NS02', 'name' => 'Nayla Service – Serpong']);
        $this->actingAs(User::factory()->admin()->forBranch($serpong)->create());
        $this->order('NS02-B1', $this->battery, 300000);

        $this->actingAs(User::factory()->owner()->create());

        $response = $this->get(route('owner.layanan', ['cabang' => 'NS01']))->assertOk();
        $this->assertSame([$this->lcd->id, null], array_column($response->viewData('byCategory'), 'id'));
        $response->assertSee('data-category-breakdown', false);

        $this->get(route('owner.layanan', ['cabang' => 'NS01', 'kategori' => 'tanpa']))->assertOk()
            ->assertSee('data-order="NS01-N1"', false)->assertDontSee('data-order="NS01-L1"', false);

        $serpongView = $this->get(route('owner.layanan', ['cabang' => 'NS02']))->assertOk();
        $this->assertSame([$this->battery->id], array_column($serpongView->viewData('byCategory'), 'id'));
    }
}
