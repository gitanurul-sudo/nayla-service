<?php

namespace Tests\Feature\Tracking;

use App\Modules\Diagnosis\Services\DiagnosisWorkflow;
use App\Modules\Diagnosis\Services\QuoteWorkflow;
use App\Modules\Orders\Enums\DeviceAccessMethod;
use App\Modules\Orders\Enums\ServiceStatus;
use App\Modules\Orders\Models\Order;
use App\Modules\Orders\Services\AssignmentService;
use App\Modules\Orders\Services\DeviceAccessVault;
use App\Modules\Orders\Services\StatusTransitionService;
use App\Modules\Tracking\Controllers\PublicTrackingController;
use App\Modules\Tracking\Models\OrderPublication;
use App\Modules\Tracking\TrackingServiceProvider;
use App\Modules\Users\Models\User;
use App\Support\Branches\Branch;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use LogicException;
use Tests\TestCase;

/**
 * Slice 4 — publikasi & cek status pelanggan (FR-PUB-07..09, FR-ADM-STS-06, AT-08, AT-10, AT-24;
 * keputusan 1a–5a 2 Des 2026).
 */
class PublicTrackingTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        $this->admin = User::factory()->admin()->create(['name' => 'Admin ITC']);
    }

    private int $seq = 0;

    /** Pesanan dengan nomor nota berformat asli KODE-YYMM-NNNN (factory memakai UJI-...). */
    private function order(array $attributes = [], string $code = 'NS01'): Order
    {
        return Order::factory()->create($attributes + ['order_number' => sprintf('%s-2612-%04d', $code, ++$this->seq)]);
    }

    private function last4(Order $order): string
    {
        return substr(preg_replace('/\D+/', '', $order->customer->phone), -4);
    }

    private function check(string $number, string $wa4): TestResponse
    {
        auth()->logout();

        return $this->post(route('customer.status.cek'), ['nomor_nota' => $number, 'wa4' => $wa4]);
    }

    private function publish(Order $order, ?string $note = null): TestResponse
    {
        return $this->actingAs($this->admin)->post(route('admin.pesanan.publikasi', $order), ['public_note' => $note]);
    }

    public function test_only_published_updates_are_visible_with_minimal_data(): void
    {
        $order = $this->order(['device_brand' => 'iPhone', 'device_model' => '11']);
        app(DeviceAccessVault::class)->record($order, DeviceAccessMethod::Pin, '739184', $this->admin->id);
        Branch::query()->whereKey($order->branch_id)->update(['address' => 'Jl. Contoh No. 1, ITC BSD']);

        // Belum dipublikasikan: status internal tidak terlihat (FR-PUB-08).
        $this->check($order->order_number, $this->last4($order))->assertRedirect(route('customer.status.hasil'));
        $this->get(route('customer.status.hasil'))->assertOk()
            ->assertHeader('Cache-Control', 'no-store, private')
            ->assertSee('Pesanan diterima')->assertSee('Belum ada update');

        $this->publish($order, 'HP sudah kami terima, antre pemeriksaan')->assertSessionHasNoErrors();
        $technician = User::factory()->teknisi()->create(['name' => 'Teknisi Rahasia']);
        app(AssignmentService::class)->assign($order, $technician, $this->admin);
        app(StatusTransitionService::class)->transitionByDiagnosis($order->fresh(), ServiceStatus::DalamPemeriksaan, $this->admin);

        $html = $this->check($order->order_number, $this->last4($order))->assertRedirect()->baseResponse->getContent();
        unset($html);
        $page = $this->get(route('customer.status.hasil'))->assertOk()
            ->assertSee('data-public-status>Baru Dicatat<', false)
            ->assertSee('HP sudah kami terima, antre pemeriksaan')
            ->assertSee('iPhone 11')
            ->assertSee('Jl. Contoh No. 1, ITC BSD')
            ->assertDontSee('Dalam Pemeriksaan')
            // CR-UJI-26 (keputusan pemilik): nama pelanggan tampil setelah nota + 4 digit WA cocok; nomor HP tetap tidak.
            ->assertSee('data-customer-name>'.e($order->customer->name).'<', false)
            ->assertDontSee($order->customer->phone)
            ->assertDontSee('739184')
            ->assertDontSee('Teknisi Rahasia')
            ->getContent();
        $this->assertStringNotContainsString('/foto/', $page, 'Foto tidak boleh publik (AT-24).');

        $this->publish($order)->assertSessionHasNoErrors();
        $this->get(route('customer.status.hasil'))->assertSee('data-public-status>Dalam Pemeriksaan<', false);
    }

    public function test_wrong_number_or_digits_get_the_same_generic_message(): void
    {
        $order = $this->order();
        $wrong = $this->last4($order) === '0000' ? '1111' : '0000';

        foreach ([[$order->order_number, $wrong], ['NS01-2612-9999', $this->last4($order)], ['ngawur', '1234'], ['NS09-2612-0001', '1234']] as [$number, $digits]) {
            $this->check($number, $digits)
                ->assertRedirect(route('customer.home').'#cek-status')
                ->assertSessionHasErrors(['tracking' => PublicTrackingController::FAILED_MESSAGE]);
        }

        $this->check($order->order_number, '12')->assertRedirect(route('customer.home').'#cek-status')->assertSessionHasErrors('tracking');
        $this->get(route('customer.status.hasil'))->assertRedirect(route('customer.home').'#cek-status');

        // 4 digit WA tidak dikembalikan ke form / session.
        $this->check($order->order_number, $wrong);
        $this->assertArrayNotHasKey('wa4', (array) session()->getOldInput());
    }

    public function test_lookup_by_fetch_answers_json_without_reload(): void
    {
        // CR-UJI-26: salah nota/WA → 422 + pesan (tetap di bagian Cek Status); benar → alamat hasil.
        $order = $this->order();
        $wrong = $this->last4($order) === '0000' ? '1111' : '0000';
        auth()->logout();

        $this->postJson(route('customer.status.cek'), ['nomor_nota' => $order->order_number, 'wa4' => $wrong])
            ->assertStatus(422)->assertExactJson(['message' => PublicTrackingController::FAILED_MESSAGE]);
        $this->postJson(route('customer.status.cek'), ['nomor_nota' => $order->order_number, 'wa4' => '12'])
            ->assertStatus(422)->assertJson(['message' => 'Isi tepat 4 angka terakhir nomor WhatsApp.']);
        $this->postJson(route('customer.status.cek'), ['nomor_nota' => $order->order_number, 'wa4' => $this->last4($order)])
            ->assertOk()->assertExactJson(['redirect' => route('customer.status.hasil')]);
        $this->get(route('customer.status.hasil'))->assertOk()->assertSee($order->order_number);

        $this->get(route('customer.home'))->assertSee('data-tracking-form', false)->assertSee('data-tracking-error', false);
    }

    public function test_number_is_case_and_space_insensitive_and_session_can_be_cleared(): void
    {
        $order = $this->order();

        $this->check(' '.strtolower($order->order_number).' ', $this->last4($order))->assertRedirect(route('customer.status.hasil'));
        $this->get(route('customer.status.hasil'))->assertOk()->assertSee($order->order_number);

        $this->post(route('customer.status.keluar'))->assertRedirect(route('customer.home').'#cek-status');
        $this->get(route('customer.status.hasil'))->assertRedirect();
    }

    public function test_lookup_is_throttled_per_ip(): void
    {
        $order = $this->order();

        for ($i = 0; $i < TrackingServiceProvider::ATTEMPTS_PER_MINUTE; $i++) {
            $this->check($order->order_number, '0000');
        }

        $this->check($order->order_number, $this->last4($order))->assertStatus(429);
    }

    public function test_order_in_other_active_branch_is_found_by_its_own_code(): void
    {
        $serpong = Branch::factory()->create(['code' => 'NS02', 'name' => 'Nayla Service – Cabang Serpong']);
        $serpongAdmin = User::factory()->admin()->forBranch($serpong)->create();
        $this->actingAs($serpongAdmin);
        $order = $this->order([], 'NS02');
        $this->assertStringStartsWith('NS02-', $order->order_number);

        $this->check($order->order_number, $this->last4($order))->assertRedirect(route('customer.status.hasil'));
        $this->get(route('customer.status.hasil'))->assertSee('data-branch-name>Nayla Service – Cabang Serpong<', false);

        // Cabang dinonaktifkan → tidak ditemukan.
        $serpong->forceFill(['is_active' => false])->save();
        $this->get(route('customer.status.hasil'))->assertRedirect();
        $this->check($order->order_number, $this->last4($order))->assertSessionHasErrors('tracking');
    }

    public function test_latest_quote_total_is_shown_and_no_approval_buttons(): void
    {
        $technician = User::factory()->teknisi()->create();
        $this->actingAs($this->admin);
        $order = $this->order();
        app(AssignmentService::class)->assign($order, $technician, $this->admin);
        $order = app(StatusTransitionService::class)->transitionByDiagnosis($order->fresh(), ServiceStatus::DalamPemeriksaan, $this->admin);
        $workflow = app(DiagnosisWorkflow::class);
        $d = $workflow->start($order, $technician);
        $d = $workflow->submit($order, ['findings' => 'x', 'recommendation' => 'y', 'estimated_total' => 850000, 'estimated_duration' => '2 jam'], $d->lock_version, $technician);
        $workflow->approve($order, $d->lock_version, $this->admin);
        $quotes = app(QuoteWorkflow::class);
        $quotes->send($order->fresh(), 850000, '2 jam', null, (string) Str::uuid(), $this->admin);
        $quotes->send($order->fresh(), 900000, '3 jam', null, (string) Str::uuid(), $this->admin);

        $this->check($order->order_number, $this->last4($order));
        $this->get(route('customer.status.hasil'))->assertOk()
            ->assertSee('data-quote-total>Rp 900.000<', false)
            ->assertDontSee('Rp 850.000')
            ->assertSee('Balas pesan WhatsApp')
            ->assertDontSee('Ya, Setujui');

        $this->get(route('customer.home'))->assertOk()->assertDontSee('localStorage')->assertDontSee('Mode Preview');
    }

    public function test_publication_rules_and_access(): void
    {
        $order = $this->order();

        $this->publish($order)->assertSessionHasNoErrors();
        $this->publish($order)->assertSessionHasErrors('public_note');
        $this->publish($order, 'Update kedua')->assertSessionHasNoErrors();
        $this->assertSame(2, OrderPublication::query()->count());

        $this->get(route('admin.pesanan.show', $order))->assertOk()->assertSee('UPDATE UNTUK PELANGGAN')->assertSee('Update kedua');

        $this->actingAs(User::factory()->teknisi()->create())->post(route('admin.pesanan.publikasi', $order))->assertForbidden();
        $serpong = Branch::factory()->create(['code' => 'NS02']);
        $this->actingAs(User::factory()->admin()->forBranch($serpong)->create())->post(route('admin.pesanan.publikasi', $order))->assertNotFound();
        $this->assertSame(2, OrderPublication::query()->count());

        $this->expectException(LogicException::class);
        OrderPublication::query()->first()->delete();
    }

    public function test_branch_address_command(): void
    {
        $this->artisan('nayla:branch-address', ['code' => 'ns01', 'address' => '  Jl. Raya   Serpong 1 '])->assertSuccessful();
        $this->assertSame('Jl. Raya Serpong 1', Branch::query()->where('code', 'NS01')->value('address'));
        $this->artisan('nayla:branch-address', ['code' => 'NS99', 'address' => 'x'])->assertFailed();
    }
}
