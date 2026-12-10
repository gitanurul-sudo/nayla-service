<?php

namespace Tests\Feature\Orders;

use App\Modules\Customers\Models\Customer;
use App\Modules\Orders\Enums\DeviceAccessMethod;
use App\Modules\Orders\Enums\ServiceStatus;
use App\Modules\Orders\Models\Order;
use App\Modules\Orders\Models\ServiceCategory;
use App\Modules\Orders\Services\DeviceAccessVault;
use App\Modules\Orders\Services\OrderPhotoStorage;
use App\Modules\Users\Models\User;
use App\Support\Audit\AuditLog;
use App\Support\Branches\Branch;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use LogicException;
use Tests\TestCase;

/**
 * Daftar & detail pesanan (slice 3.2.5): AC-04, 18, 22, 28, 46–51, 57; O5, G12a, G14a, TS-3.
 */
class OrderDetailTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake(OrderPhotoStorage::DISK);
        $this->admin = User::factory()->admin()->create();
        $this->actingAs($this->admin);
    }

    private function orderWithPhoto(array $attributes = []): Order
    {
        $order = Order::factory()->create($attributes);
        $path = "orders/{$order->id}/awal.jpg";
        Storage::disk(OrderPhotoStorage::DISK)->put($path, 'jpeg-bytes');
        $order->photos()->create([
            'stage' => 'penerimaan', 'is_initial' => true, 'disk' => OrderPhotoStorage::DISK,
            'path' => $path, 'mime' => 'image/jpeg', 'size_bytes' => 10, 'uploaded_by' => $this->admin->id,
        ]);
        $order->statusHistories()->create(['to_status' => ServiceStatus::BaruDicatat, 'changed_by' => $this->admin->id]);

        return $order;
    }

    private function actAsOtherBranchAdmin(): void
    {
        $this->actingAs(User::factory()->admin()->forBranch(Branch::factory()->create())->create());
    }

    // ---- daftar -------------------------------------------------------------

    public function test_list_shows_only_this_branch_with_search_and_filter(): void
    {
        $mine = Order::factory()->create(['device_model' => 'Redmi Note 12']);
        Order::factory()->create(['device_model' => 'iPhone 11'])->forceFill(['service_status' => ServiceStatus::Dibatalkan])->save();

        $this->actAsOtherBranchAdmin();
        $other = Order::factory()->create(['device_model' => 'Cabang Lain X']);
        $this->actingAs($this->admin);

        $this->get(route('admin.pesanan'))
            ->assertOk()->assertSee($mine->order_number)->assertDontSee($other->order_number)
            ->assertSeeText('2 pesanan tercatat');

        $this->get(route('admin.pesanan', ['q' => 'redmi']))->assertSee('Redmi Note 12')->assertDontSee('iPhone 11');
        $this->get(route('admin.pesanan', ['status' => 'dibatalkan']))->assertSee('iPhone 11')->assertDontSee('Redmi Note 12');
    }

    public function test_list_avoids_n_plus_one(): void
    {
        Order::factory()->count(10)->create();
        \DB::enableQueryLog();

        $this->get(route('admin.pesanan'))->assertOk();

        $this->assertLessThan(15, count(\DB::getQueryLog()), 'Daftar pesanan wajib eager load (tanpa N+1).');
    }

    // ---- detail & isolasi: AC-18, AC-28 ---------------------------------------

    public function test_detail_shows_photos_and_history(): void
    {
        $order = $this->orderWithPhoto();

        $this->get(route('admin.pesanan.show', $order))
            ->assertOk()
            ->assertSee('Foto awal')
            ->assertSee('RIWAYAT STATUS')
            ->assertSee(route('admin.pesanan.foto', [$order, $order->photos->first()]), false);
    }

    public function test_other_branch_cannot_open_order_photo_or_access(): void
    {
        $order = $this->orderWithPhoto();
        app(DeviceAccessVault::class)->record($order, DeviceAccessMethod::Pin, '1234', $this->admin->id);
        $photo = $order->photos()->first();

        $this->actAsOtherBranchAdmin();

        $this->get(route('admin.pesanan.show', $order))->assertNotFound();
        $this->get(route('admin.pesanan.foto', [$order, $photo]))->assertNotFound();
        $this->post(route('admin.pesanan.akses', $order))->assertNotFound();
        $this->get(route('admin.pesanan.koreksi', $order))->assertNotFound();
        $this->assertSame(0, AuditLog::query()->count());
    }

    // ---- foto: AC-04, 48, 49 ------------------------------------------------

    public function test_photo_is_private_and_not_cached(): void
    {
        $order = $this->orderWithPhoto();
        $photo = $order->photos()->first();

        $response = $this->get(route('admin.pesanan.foto', [$order, $photo]))->assertOk();
        $this->assertStringContainsString('no-store', $response->headers->get('Cache-Control'));

        // Foto milik pesanan lain lewat URL pesanan ini → 404.
        $another = $this->orderWithPhoto();
        $this->get(route('admin.pesanan.foto', [$order, $another->photos()->first()]))->assertNotFound();

        $this->actingAs(User::factory()->teknisi()->create());
        $this->get(route('admin.pesanan.foto', [$order, $photo]))->assertForbidden();

        auth()->logout();
        $this->get(route('admin.pesanan.foto', [$order, $photo]))->assertRedirect(route('login'));
    }

    public function test_admin_adds_additional_photos_labelled_differently(): void
    {
        $order = $this->orderWithPhoto();

        $this->post(route('admin.pesanan.foto.store', $order), ['photos' => [UploadedFile::fake()->image('baru.jpg')]])
            ->assertRedirect(route('admin.pesanan.show', $order));

        $added = $order->photos()->where('is_initial', false)->sole();
        $this->assertSame('penerimaan', $added->stage->value);
        $this->assertSame($this->admin->id, $added->uploaded_by);
        $this->get(route('admin.pesanan.show', $order))->assertSee('Foto tambahan')->assertSee('Foto awal');
    }

    public function test_reception_photo_total_is_capped_at_15(): void
    {
        $order = $this->orderWithPhoto(); // 1 foto awal

        for ($i = 0; $i < 2; $i++) {
            $this->post(route('admin.pesanan.foto.store', $order), [
                'photos' => array_map(fn () => UploadedFile::fake()->image('x.jpg'), range(1, 5)),
            ])->assertSessionHasNoErrors();
        }
        $this->assertSame(11, $order->photos()->count());

        $this->post(route('admin.pesanan.foto.store', $order), [
            'photos' => array_map(fn () => UploadedFile::fake()->image('x.jpg'), range(1, 5)),
        ])->assertSessionHasErrors('photos');

        $this->assertSame(11, $order->photos()->count());
        $this->assertCount(11, Storage::disk(OrderPhotoStorage::DISK)->allFiles());

        $this->post(route('admin.pesanan.foto.store', $order), [
            'photos' => array_map(fn () => UploadedFile::fake()->image('x.jpg'), range(1, 6)),
        ])->assertSessionHasErrors('photos');
    }

    public function test_teknisi_cannot_add_photos(): void
    {
        $order = $this->orderWithPhoto();
        $this->actingAs(User::factory()->teknisi()->create());

        $this->post(route('admin.pesanan.foto.store', $order), ['photos' => [UploadedFile::fake()->image('x.jpg')]])
            ->assertForbidden();
    }

    public function test_initial_photo_cannot_be_deleted_or_replaced(): void
    {
        $photo = $this->orderWithPhoto()->photos()->first();

        try {
            $photo->update(['path' => 'lain.jpg']);
            $this->fail('Foto awal tidak boleh diubah.');
        } catch (LogicException) {
        }

        $this->expectException(LogicException::class);
        $photo->delete();
    }

    // ---- koreksi & tanpa edit biasa: AC-46, AC-47 -----------------------------

    public function test_no_plain_update_routes_exist(): void
    {
        $order = Order::factory()->create();

        $this->put(route('admin.pesanan.show', $order), ['device_model' => 'X'])->assertStatus(405);
        $this->patch(route('admin.pesanan.show', $order), ['device_model' => 'X'])->assertStatus(405);
        $this->delete(route('admin.pesanan.show', $order))->assertStatus(405);
    }

    /**
     * @return array<string, mixed>
     */
    private function correctionPayload(Order $order, array $overrides = []): array
    {
        return array_merge([
            'device_brand' => $order->device_brand,
            'device_model' => $order->device_model,
            'complaint' => $order->complaint,
            'accessories' => $order->accessories,
            'physical_condition' => $order->physical_condition,
            'service_category_id' => $order->service_category_id,
            'service_mode' => $order->service_mode?->value,
            'alt_phone' => null,
            'alt_contact_name' => null,
            'reason' => 'Salah ketik saat penerimaan',
        ], $overrides);
    }

    public function test_admin_can_switch_service_mode_quickly_and_it_is_recorded(): void
    {
        $order = Order::factory()->create(['service_mode' => 'ditunggu']);

        $this->get(route('admin.pesanan.show', $order))->assertOk()->assertSee('Ubah ke Ditinggal');

        $this->post(route('admin.pesanan.mode', $order))
            ->assertRedirect(route('admin.pesanan.show', $order))
            ->assertSessionHas('status', 'Mode layanan diubah menjadi Ditinggal.');

        $this->assertSame('ditinggal', $order->fresh()->service_mode->value);
        $this->assertDatabaseHas('order_corrections', [
            'order_id' => $order->id, 'field' => 'service_mode', 'old_value' => 'ditunggu', 'new_value' => 'ditinggal',
        ]);

        $order->forceFill(['service_status' => 'selesai'])->save();
        $this->post(route('admin.pesanan.mode', $order))->assertSessionHasErrors('service_mode');
        $this->assertSame('ditinggal', $order->fresh()->service_mode->value);
    }

    public function test_correction_requires_reason_and_records_old_and_new(): void
    {
        $order = Order::factory()->create(['device_model' => 'Galaxy A52']);

        $this->post(route('admin.pesanan.koreksi.store', $order), $this->correctionPayload($order, ['device_model' => 'Galaxy A53', 'reason' => '']))
            ->assertSessionHasErrors('reason');
        $this->assertSame('Galaxy A52', $order->fresh()->device_model);

        $this->post(route('admin.pesanan.koreksi.store', $order), $this->correctionPayload($order, ['device_model' => 'Galaxy A53', 'alt_phone' => '0813 1111 2222']))
            ->assertRedirect(route('admin.pesanan.show', $order));

        $this->assertSame('Galaxy A53', $order->fresh()->device_model);
        $this->assertSame(2, $order->corrections()->count());
        $model = $order->corrections()->where('field', 'device_model')->sole();
        $this->assertSame(['Galaxy A52', 'Galaxy A53', $this->admin->id], [$model->old_value, $model->new_value, $model->corrected_by]);
        $this->assertNotNull($model->created_at);
        $this->assertSame('+6281311112222', $order->corrections()->where('field', 'alt_phone')->sole()->new_value);

        $this->get(route('admin.pesanan.show', $order))->assertSee('Salah ketik saat penerimaan')->assertSee('Galaxy A52');
    }

    public function test_correction_ignores_fields_outside_g12a(): void
    {
        $order = Order::factory()->create();
        $original = $order->only(['order_number', 'customer_id', 'priority', 'service_status', 'branch_id']);

        $this->post(route('admin.pesanan.koreksi.store', $order), $this->correctionPayload($order, [
            'device_brand' => 'Xiaomi',
            'order_number' => 'PALSU-1',
            'customer_id' => Customer::factory()->create()->id,
            'priority' => 'tinggi',
            'service_status' => 'selesai',
            'branch_id' => Branch::factory()->create()->id,
        ]))->assertSessionHasNoErrors();

        $fresh = $order->fresh();
        $this->assertSame('Xiaomi', $fresh->device_brand);
        $this->assertEquals($original, $fresh->only(array_keys($original)));
        $this->assertSame(['device_brand'], $order->corrections()->pluck('field')->all());
    }

    public function test_correction_without_changes_is_rejected(): void
    {
        $order = Order::factory()->create();

        $this->post(route('admin.pesanan.koreksi.store', $order), $this->correctionPayload($order))
            ->assertSessionHasErrors('reason');
        $this->assertSame(0, $order->corrections()->count());
    }

    public function test_correction_keeps_inactive_old_category_but_rejects_new_inactive(): void
    {
        $old = ServiceCategory::factory()->create();
        $order = Order::factory()->create(['service_category_id' => $old->id]);
        $old->deactivate();
        $otherInactive = ServiceCategory::factory()->inactive()->create();

        $this->get(route('admin.pesanan.koreksi', $order))->assertOk()->assertSee('(nonaktif)');

        $this->post(route('admin.pesanan.koreksi.store', $order), $this->correctionPayload($order, ['device_model' => 'Baru']))
            ->assertSessionHasNoErrors();

        $this->post(route('admin.pesanan.koreksi.store', $order), $this->correctionPayload($order->fresh(), ['service_category_id' => $otherInactive->id]))
            ->assertSessionHasErrors('service_category_id');
    }

    public function test_teknisi_cannot_correct(): void
    {
        $order = Order::factory()->create();
        $this->actingAs(User::factory()->teknisi()->create());

        $this->get(route('admin.pesanan.koreksi', $order))->assertForbidden();
        $this->post(route('admin.pesanan.koreksi.store', $order), $this->correctionPayload($order, ['device_model' => 'X']))->assertForbidden();
    }

    // ---- nilai akses: AC-50, 51, 57 -------------------------------------------

    public function test_access_value_is_not_in_html_and_reveal_is_no_store_and_audited(): void
    {
        $order = $this->orderWithPhoto();
        app(DeviceAccessVault::class)->record($order, DeviceAccessMethod::Pola, '1-5-9-6', $this->admin->id);

        $this->get(route('admin.pesanan.show', $order))
            ->assertOk()->assertDontSee('1-5-9-6')->assertSee('id="revealAccess"', false);

        $response = $this->postJson(route('admin.pesanan.akses', $order))
            ->assertOk()->assertJson(['value' => '1-5-9-6']);
        $this->assertStringContainsString('no-store', $response->headers->get('Cache-Control'));

        $log = AuditLog::query()->sole();
        $this->assertSame(['device_access.viewed', 'order', $order->id, $order->branch_id, $this->admin->id, 'admin'],
            [$log->action, $log->subject_type, (int) $log->subject_id, (int) $log->branch_id, (int) $log->user_id, $log->user_role]);
        $this->assertStringNotContainsString('1-5-9-6', json_encode($log->getAttributes()));

        // Audit tidak tampil di riwayat/timeline pesanan.
        $this->get(route('admin.pesanan.show', $order))->assertDontSee('device_access.viewed');
    }

    public function test_reveal_rules(): void
    {
        $order = Order::factory()->create();
        app(DeviceAccessVault::class)->record($order, DeviceAccessMethod::TidakPerlu, null, $this->admin->id);
        $this->post(route('admin.pesanan.akses', $order))->assertNotFound();

        $terminal = Order::factory()->create();
        app(DeviceAccessVault::class)->record($terminal, DeviceAccessMethod::Pin, '1234', $this->admin->id);
        $terminal->forceFill(['service_status' => ServiceStatus::Dibatalkan])->save();
        $this->post(route('admin.pesanan.akses', $terminal))->assertNotFound();

        $this->get(route('admin.pesanan.akses', $terminal))->assertStatus(405);

        $this->actingAs(User::factory()->teknisi()->create());
        $this->post(route('admin.pesanan.akses', $terminal))->assertForbidden();

        auth()->logout();
        $this->post(route('admin.pesanan.akses', $terminal))->assertRedirect(route('login'));

        $this->assertSame(0, AuditLog::query()->count());
    }

    public function test_audit_log_is_append_only(): void
    {
        $order = Order::factory()->create();
        app(DeviceAccessVault::class)->record($order, DeviceAccessMethod::Pin, '1234', $this->admin->id);
        $this->post(route('admin.pesanan.akses', $order))->assertOk();

        $this->expectException(LogicException::class);
        AuditLog::query()->sole()->delete();
    }

    // ---- riwayat di detail pelanggan: AC-22 -----------------------------------

    public function test_customer_detail_links_to_branch_history(): void
    {
        $customer = Customer::factory()->create();

        $this->get(route('admin.pelanggan.show', $customer))
            ->assertOk()
            ->assertSee(route('admin.pelanggan.riwayat', $customer), false)
            ->assertSee('Riwayat Servis (cabang ini)');
    }
}
