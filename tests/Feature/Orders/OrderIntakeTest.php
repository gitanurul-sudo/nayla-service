<?php

namespace Tests\Feature\Orders;

use App\Modules\Customers\Models\Customer;
use App\Modules\Orders\Enums\DeviceAccessMethod;
use App\Modules\Orders\Enums\Priority;
use App\Modules\Orders\Enums\ServiceStatus;
use App\Modules\Orders\Models\Order;
use App\Modules\Orders\Models\OrderDeviceAccess;
use App\Modules\Orders\Models\OrderNumberSequence;
use App\Modules\Orders\Models\OrderPhoto;
use App\Modules\Orders\Models\ServiceCategory;
use App\Modules\Orders\Services\DeviceAccessVault;
use App\Modules\Orders\Services\OrderIntakeService;
use App\Modules\Orders\Services\OrderNumberGenerator;
use App\Modules\Users\Models\User;
use App\Support\Branches\Branch;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RuntimeException;
use Tests\TestCase;

/**
 * Penerimaan pesanan (slice 3.2.4): AC-03, 06, 07, 09, 21, 25–27, 29–36, 39–43, 52.
 */
class OrderIntakeTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake(OrderIntakeService::PHOTO_DISK);
        $this->admin = User::factory()->admin()->create();
        $this->actingAs($this->admin);
    }

    /**
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    private function payload(array $overrides = []): array
    {
        return array_merge([
            'submission_token' => (string) Str::uuid(),
            'new_customer_name' => 'Budi Santoso',
            'new_customer_phone' => '0812 3456 7890',
            'device_brand' => 'Samsung',
            'device_model' => 'Galaxy A52',
            'service_mode' => 'ditinggal',
            'complaint' => 'Layar retak',
            'accessories' => 'Tidak ada',
            'physical_condition' => 'Lecet sudut',
            'device_access_method' => 'pin',
            'device_access_secret' => '482915',
            'photos' => [UploadedFile::fake()->image('depan.jpg'), UploadedFile::fake()->image('belakang.png')],
        ], $overrides);
    }

    private function textFileNamedJpg(): UploadedFile
    {
        $path = tempnam(sys_get_temp_dir(), 'nayla');
        file_put_contents($path, 'ini bukan gambar');

        return new UploadedFile($path, 'palsu.jpg', 'image/jpeg', null, true);
    }

    private function storedFiles(): array
    {
        return Storage::disk(OrderIntakeService::PHOTO_DISK)->allFiles();
    }

    // ---- simpan berhasil ----------------------------------------------------

    public function test_admin_creates_order_with_new_profile(): void
    {
        $response = $this->post(route('admin.pesanan.store'), $this->payload());

        $order = Order::query()->sole();
        $response->assertRedirect(route('admin.pesanan.show', $order));
        $response->assertSessionHas('status');

        $this->assertMatchesRegularExpression('/^NS01-\d{4}-0001$/', $order->order_number);
        $this->assertSame(ServiceStatus::BaruDicatat, $order->service_status);
        $this->assertSame(Priority::Normal, $order->priority);
        $this->assertSame('+6281234567890', $order->customer->phone);
        $this->assertSame($this->admin->id, $order->received_by);

        $history = $order->statusHistories()->sole();
        $this->assertNull($history->from_status);
        $this->assertSame(ServiceStatus::BaruDicatat, $history->to_status);

        $this->assertSame(2, $order->photos()->where('is_initial', true)->where('stage', 'penerimaan')->count());
        $this->assertCount(2, $this->storedFiles());
        foreach ($order->photos as $photo) {
            Storage::disk(OrderIntakeService::PHOTO_DISK)->assertExists($photo->path);
            $this->assertStringStartsWith("orders/{$order->id}/", $photo->path);
        }

        $this->assertSame('482915', app(DeviceAccessVault::class)->reveal($order->deviceAccess));
    }

    public function test_admin_creates_order_for_existing_profile_without_changing_it(): void
    {
        $customer = Customer::factory()->create(['name' => 'Siti', 'phone' => '+6281200001111', 'address' => 'Jl. Lama']);
        $before = $customer->fresh()->toArray();

        $this->post(route('admin.pesanan.store'), $this->payload([
            'customer_id' => $customer->id,
            'new_customer_name' => null,
            'new_customer_phone' => null,
            'alt_phone' => '0813 9999 8888',
            'alt_contact_name' => 'Ibu Ani',
        ]))->assertSessionHasNoErrors();

        $order = Order::query()->sole();
        $this->assertSame($customer->id, $order->customer_id);
        $this->assertSame('+6281399998888', $order->alt_phone);
        $this->assertSame('Ibu Ani', $order->alt_contact_name);
        // AC-07, AC-31: profil lama tidak berubah.
        $this->assertSame($before, $customer->fresh()->toArray());
        $this->assertSame(1, Customer::query()->count());
    }

    public function test_service_mode_is_required_and_initial_need_is_gone(): void
    {
        $this->get(route('admin.pesanan.create', ['wa' => '0812-3456-7890', 'baru' => 1]))->assertOk()
            ->assertSee('name="service_mode" required', false)->assertDontSee('name="initial_need"', false);

        $this->post(route('admin.pesanan.store'), $this->payload(['service_mode' => '']))
            ->assertSessionHasErrors('service_mode');

        $this->assertSame(0, Order::query()->count());
    }

    public function test_category_is_required_once_an_active_category_exists(): void
    {
        // Katalog kosong → boleh tanpa kategori (D12).
        $this->post(route('admin.pesanan.store'), $this->payload())->assertSessionHasNoErrors();

        $category = ServiceCategory::factory()->create();
        $this->post(route('admin.pesanan.store'), $this->payload())
            ->assertSessionHasErrors(['service_category_id' => 'Pilih kategori layanan.']);
        $this->post(route('admin.pesanan.store'), $this->payload(['service_category_id' => $category->id, 'new_customer_phone' => '081311112222']))
            ->assertSessionHasNoErrors();

        $this->assertSame([null, $category->id], Order::query()->orderBy('id')->pluck('service_category_id')->all());
    }

    public function test_inactive_category_is_rejected(): void
    {
        $category = ServiceCategory::factory()->inactive()->create();

        $this->post(route('admin.pesanan.store'), $this->payload(['service_category_id' => $category->id]))
            ->assertSessionHasErrors('service_category_id');
    }

    public function test_accessories_and_physical_condition_are_required(): void
    {
        $this->post(route('admin.pesanan.store'), $this->payload(['accessories' => '', 'physical_condition' => ' ']))
            ->assertSessionHasErrors(['accessories', 'physical_condition']);
    }

    public function test_service_mode_values(): void
    {
        $this->post(route('admin.pesanan.store'), $this->payload(['service_mode' => 'kilat']))
            ->assertSessionHasErrors('service_mode');

        $this->post(route('admin.pesanan.store'), $this->payload(['service_mode' => 'ditunggu', 'priority' => 'normal']))
            ->assertSessionHasNoErrors();

        // AC-34: mode layanan tidak mengubah status/prioritas.
        $order = Order::query()->sole();
        $this->assertSame('ditunggu', $order->service_mode->value);
        $this->assertSame(ServiceStatus::BaruDicatat, $order->service_status);
        $this->assertSame(Priority::Normal, $order->priority);
    }

    public function test_alt_contact_name_requires_alt_phone(): void
    {
        $this->post(route('admin.pesanan.store'), $this->payload(['alt_contact_name' => 'Ibu Ani']))
            ->assertSessionHasErrors('alt_contact_name');
    }

    public function test_branch_id_in_input_is_ignored(): void
    {
        $other = Branch::factory()->create();

        $this->post(route('admin.pesanan.store'), $this->payload(['branch_id' => $other->id]))
            ->assertSessionHasNoErrors();

        $this->assertSame((int) $this->admin->branch_id, Order::query()->sole()->branch_id);
    }

    // ---- profil: N1, H3 -----------------------------------------------------

    public function test_customer_id_and_new_profile_together_are_rejected(): void
    {
        $customer = Customer::factory()->create();

        $this->post(route('admin.pesanan.store'), $this->payload(['customer_id' => $customer->id]))
            ->assertSessionHasErrors('customer_id');

        $this->post(route('admin.pesanan.store'), $this->payload(['customer_id' => 999999, 'new_customer_name' => null, 'new_customer_phone' => null]))
            ->assertSessionHasErrors('customer_id');

        $this->assertSame(0, Order::query()->count());
    }

    public function test_new_profile_with_shared_number_needs_confirmation(): void
    {
        Customer::factory()->create(['phone' => '+6281234567890']);

        $this->post(route('admin.pesanan.store'), $this->payload())
            ->assertSessionHasErrors('confirm_shared_phone');
        $this->assertSame(1, Customer::query()->count());

        $this->post(route('admin.pesanan.store'), $this->payload(['confirm_shared_phone' => '+6281234567890']))
            ->assertSessionHasNoErrors();
        $this->assertSame(2, Customer::query()->count());
    }

    // ---- foto: AC-03 --------------------------------------------------------

    public function test_branch_single_technician_is_assigned_automatically(): void
    {
        $technician = User::factory()->teknisi()->create(['branch_id' => $this->admin->branch_id]);

        $this->post(route('admin.pesanan.store'), $this->payload())->assertSessionHasNoErrors();

        $assignment = Order::query()->sole()->activeAssignment;
        $this->assertSame($technician->id, (int) $assignment->technician_id);
        $this->assertSame(\App\Modules\Orders\Services\AssignmentService::AUTO_NOTE, $assignment->note);
    }

    public function test_two_technician_accounts_leave_choice_to_admin(): void
    {
        User::factory()->teknisi()->count(2)->create(['branch_id' => $this->admin->branch_id]);

        $this->post(route('admin.pesanan.store'), $this->payload())->assertSessionHasNoErrors();

        $this->assertNull(Order::query()->sole()->activeAssignment);
    }

    public function test_photos_are_optional_at_intake(): void
    {
        $this->post(route('admin.pesanan.store'), $this->payload(['photos' => []]))->assertSessionHasNoErrors();

        $order = Order::query()->sole();
        $this->assertSame(0, $order->photos()->count());
        $this->get(route('admin.pesanan.show', $order))->assertOk()->assertSee('Belum ada foto');
    }

    public function test_invalid_photos_are_rejected_without_leftovers(): void
    {
        $cases = [
            'enam foto' => array_fill(0, 6, UploadedFile::fake()->image('x.jpg')),
            'format salah' => [UploadedFile::fake()->create('nota.pdf', 10, 'application/pdf')],
            'terlalu besar' => [UploadedFile::fake()->image('besar.jpg')->size(5121)],
            // File teks asli bernama .jpg: deteksi isi di server menolak (bukan percaya ekstensi).
            'ekstensi palsu' => [$this->textFileNamedJpg()],
        ];

        foreach ($cases as $label => $photos) {
            $response = $this->post(route('admin.pesanan.store'), $this->payload(['photos' => $photos]));
            $this->assertTrue(session('errors')?->hasAny(['photos', 'photos.0']) ?? false, "Kasus '{$label}' seharusnya ditolak.");
            $response->assertRedirect();
        }

        $this->assertSame(0, Order::query()->count());
        $this->assertSame(0, Customer::query()->count());
        $this->assertSame([], $this->storedFiles());
    }

    // ---- kegagalan di tengah transaksi: AC-32, 39, 40 -------------------------

    public function test_photo_write_failure_leaves_nothing_behind(): void
    {
        $this->app->bind(OrderIntakeService::class, fn ($app) => new class($app->make(OrderNumberGenerator::class), $app->make(DeviceAccessVault::class)) extends OrderIntakeService
        {
            private int $calls = 0;

            protected function storePhoto(Order $order, UploadedFile $photo): string
            {
                if (++$this->calls === 2) {
                    throw new RuntimeException('Disk penuh (simulasi).');
                }

                return parent::storePhoto($order, $photo);
            }
        });
        $this->withoutExceptionHandling();

        try {
            $this->post(route('admin.pesanan.store'), $this->payload());
            $this->fail('Seharusnya gagal.');
        } catch (RuntimeException $e) {
            $this->assertSame('Disk penuh (simulasi).', $e->getMessage());
        }

        $this->assertSame(0, Order::query()->count());
        $this->assertSame(0, Customer::query()->count()); // AC-32: tanpa profil yatim
        $this->assertSame(0, OrderPhoto::query()->count());
        $this->assertSame(0, OrderDeviceAccess::query()->count());
        $this->assertSame(0, OrderNumberSequence::query()->count());
        $this->assertSame([], $this->storedFiles());
    }

    public function test_failure_after_photos_are_written_deletes_the_files(): void
    {
        $created = 0;
        OrderPhoto::created(function () use (&$created) {
            if (++$created === 2) {
                throw new RuntimeException('Commit gagal (simulasi).');
            }
        });
        $this->withoutExceptionHandling();

        try {
            $this->post(route('admin.pesanan.store'), $this->payload());
            $this->fail('Seharusnya gagal.');
        } catch (RuntimeException) {
        }

        $this->assertSame(0, Order::query()->count());
        $this->assertSame([], $this->storedFiles());
    }

    // ---- idempotensi: AC-41, 42 ---------------------------------------------

    public function test_resubmitting_the_same_token_keeps_one_order(): void
    {
        $payload = $this->payload();

        $this->post(route('admin.pesanan.store'), $payload);
        $order = Order::query()->sole();

        $payload['photos'] = [UploadedFile::fake()->image('lagi.jpg')];
        $this->post(route('admin.pesanan.store'), $payload)
            ->assertRedirect(route('admin.pesanan.show', $order));

        $this->assertSame(1, Order::query()->count());
        $this->assertSame(1, Customer::query()->count());
        $this->assertCount(2, $this->storedFiles());
    }

    public function test_concurrent_request_with_same_token_returns_winner_and_cleans_files(): void
    {
        $token = (string) Str::uuid();
        $winner = Order::factory()->create(['submission_token' => $token]);

        // Simulasi balapan: pengecekan awal belum melihat pemenang.
        $this->app->bind(OrderIntakeService::class, fn ($app) => new class($app->make(OrderNumberGenerator::class), $app->make(DeviceAccessVault::class)) extends OrderIntakeService
        {
            private bool $first = true;

            protected function findByToken(string $token): ?Order
            {
                if ($this->first) {
                    $this->first = false;

                    return null;
                }

                return parent::findByToken($token);
            }
        });

        $this->post(route('admin.pesanan.store'), $this->payload(['submission_token' => $token]))
            ->assertRedirect(route('admin.pesanan.show', $winner));

        $this->assertSame(1, Order::query()->count());
        $this->assertSame([], $this->storedFiles());
        $this->assertSame(1, Customer::query()->count()); // hanya pelanggan milik pemenang
    }

    // ---- rahasia: AC-52 -----------------------------------------------------

    public function test_secret_is_not_flashed_after_validation_failure(): void
    {
        $this->post(route('admin.pesanan.store'), $this->payload(['device_brand' => '', 'device_access_secret' => '7777']))
            ->assertSessionHasErrors('device_brand')
            ->assertSessionHasInput('device_model', 'Galaxy A52')
            ->assertSessionMissing('_old_input.device_access_secret');
    }

    public function test_pin_and_pattern_accept_loose_typing(): void
    {
        $this->post(route('admin.pesanan.store'), $this->payload(['device_access_method' => 'pola', 'device_access_secret' => ' 1596 ']))
            ->assertSessionHasNoErrors();
        $vault = app(\App\Modules\Orders\Services\DeviceAccessVault::class);
        $this->assertSame('1-5-9-6', $vault->reveal(Order::query()->sole()->deviceAccess));

        $this->post(route('admin.pesanan.store'), $this->payload(['device_access_method' => 'pin', 'device_access_secret' => '1234 56', 'new_customer_phone' => '0812 0000 1111']))
            ->assertSessionHasNoErrors();
        $this->assertSame('123456', $vault->reveal(Order::query()->latest('id')->first()->deviceAccess));

        // Password tidak pernah diubah (spasi bisa jadi bagian password).
        $this->post(route('admin.pesanan.store'), $this->payload(['device_access_method' => 'password', 'device_access_secret' => 'Ab 12', 'new_customer_phone' => '0812 0000 2222']))
            ->assertSessionHasNoErrors();
        $this->assertSame('Ab 12', $vault->reveal(Order::query()->latest('id')->first()->deviceAccess));
    }

    public function test_device_access_rules(): void
    {
        $this->post(route('admin.pesanan.store'), $this->payload(['device_access_method' => 'pin', 'device_access_secret' => '12a4']))
            ->assertSessionHasErrors('device_access_secret');
        $this->post(route('admin.pesanan.store'), $this->payload(['device_access_method' => 'pola', 'device_access_secret' => '1-1-2-3']))
            ->assertSessionHasErrors('device_access_secret');
        $this->post(route('admin.pesanan.store'), $this->payload(['device_access_method' => 'tidak_perlu', 'device_access_secret' => '1234']))
            ->assertSessionHasErrors('device_access_secret');
        $this->post(route('admin.pesanan.store'), $this->payload(['device_access_method' => 'password', 'device_access_secret' => '']))
            ->assertSessionHasErrors('device_access_secret');

        $this->post(route('admin.pesanan.store'), $this->payload(['device_access_method' => 'dibuka_pelanggan', 'device_access_secret' => '']))
            ->assertSessionHasNoErrors();
        $access = Order::query()->sole()->deviceAccess;
        $this->assertSame(DeviceAccessMethod::DibukaPelanggan, $access->method);
        $this->assertNull($access->secret);
    }

    public function test_secret_never_appears_in_pages(): void
    {
        $this->post(route('admin.pesanan.store'), $this->payload(['device_access_secret' => '482915']));
        $order = Order::query()->sole();

        $this->get(route('admin.pesanan.show', $order))->assertOk()->assertDontSee('482915')->assertSee('PIN');
        $this->get(route('admin.pesanan.create', ['wa' => '081234567890', 'customer' => $order->customer_id]))
            ->assertOk()->assertDontSee('482915');
    }

    public function test_waiting_customer_is_flagged_in_lists(): void
    {
        $this->post(route('admin.pesanan.store'), $this->payload(['service_mode' => 'ditunggu']))->assertSessionHasNoErrors();
        $order = Order::query()->sole();

        $this->get(route('admin.pesanan'))->assertOk()->assertSee('data-waiting', false);
        $this->get(route('admin.pesanan.show', $order))->assertOk()->assertSee('data-waiting', false);

        $order->forceFill(['service_mode' => 'ditinggal'])->save();
        $this->get(route('admin.pesanan'))->assertOk()->assertDontSee('data-waiting', false);
    }

    // ---- kandidat & riwayat: AC-06, 25–27, 36, 43 ---------------------------

    public function test_all_profiles_with_exact_number_are_listed_without_auto_link(): void
    {
        Customer::factory()->create(['name' => 'Ayah Budi', 'phone' => '+6281234567890']);
        Customer::factory()->create(['name' => 'Anak Budi', 'phone' => '+6281234567890']);
        Customer::factory()->create(['name' => 'Mirip Tapi Beda', 'phone' => '+62812345678901']);

        $this->get(route('admin.pesanan.create', ['wa' => '0812-3456-7890']))
            ->assertOk()
            ->assertSee('Ayah Budi')
            ->assertSee('Anak Budi')
            ->assertDontSee('Mirip Tapi Beda')
            ->assertDontSee('name="customer_id"', false) // belum memilih → form belum tampil
            ->assertSee('Pilih profil ini');
    }

    public function test_summary_counts_only_this_branch_per_profile(): void
    {
        $father = Customer::factory()->create(['name' => 'Ayah', 'phone' => '+6281234567890']);
        $child = Customer::factory()->create(['name' => 'Anak', 'phone' => '+6281234567890']);

        Order::factory()->count(2)->create(['customer_id' => $father->id]);
        Order::factory()->create(['customer_id' => $father->id])->forceFill(['service_status' => ServiceStatus::Dibatalkan])->save();

        // Pesanan cabang lain tidak ikut dihitung (H1).
        $otherAdmin = User::factory()->admin()->forBranch(Branch::factory()->create())->create();
        $this->actingAs($otherAdmin);
        Order::factory()->count(4)->create(['customer_id' => $child->id]);
        $this->actingAs($this->admin);

        $this->get(route('admin.pesanan.create', ['wa' => '081234567890']))
            ->assertOk()
            ->assertSeeInOrder(['Ayah', '3 pesanan', 'Berjalan 2', 'Selesai 0', 'Batal 1', 'Pesanan terakhir'])
            ->assertSeeInOrder(['Anak', '0 pesanan', 'Berjalan 0', 'Pesanan terakhir', '—']);
    }

    public function test_selected_profile_shows_ten_latest_and_see_all_link(): void
    {
        $customer = Customer::factory()->create(['phone' => '+6281234567890']);
        $orders = Order::factory()->count(12)->create(['customer_id' => $customer->id]);

        $response = $this->get(route('admin.pesanan.create', ['wa' => '081234567890', 'customer' => $customer->id]))
            ->assertOk()
            ->assertSee('Lihat Semua Riwayat')
            ->assertSee(route('admin.pelanggan.riwayat', $customer->id), false)
            ->assertSee('name="customer_id"', false);

        // Nomor nota factory berawalan "UJI-"; hanya 10 yang tampil di tabel riwayat.
        $this->assertSame(10, substr_count($response->getContent(), '>UJI-'));
        $this->get(route('admin.pelanggan.riwayat', $customer->id))->assertOk()->assertSee($orders->first()->order_number);
    }

    public function test_selected_customer_must_match_the_number(): void
    {
        $customer = Customer::factory()->create(['phone' => '+6281200001111']);

        $this->get(route('admin.pesanan.create', ['wa' => '081234567890', 'customer' => $customer->id]))
            ->assertOk()
            ->assertDontSee('name="customer_id"', false);
    }

    public function test_invalid_number_shows_message(): void
    {
        $this->get(route('admin.pesanan.create', ['wa' => '021555777']))
            ->assertOk()
            ->assertSee('Nomor WhatsApp harus nomor HP Indonesia');
    }

    // ---- otorisasi: AC-35, isolasi --------------------------------------------

    public function test_teknisi_and_guest_cannot_access_intake_or_history(): void
    {
        $customer = Customer::factory()->create();
        $urls = [
            ['get', route('admin.pesanan.create', ['wa' => '081234567890'])],
            ['get', route('admin.pelanggan.riwayat', $customer->id)],
            ['post', route('admin.pesanan.store')],
        ];

        $this->actingAs(User::factory()->teknisi()->create());
        foreach ($urls as [$method, $url]) {
            $this->{$method}($url)->assertForbidden();
        }

        auth()->logout();
        foreach ($urls as [$method, $url]) {
            $this->{$method}($url)->assertRedirect(route('login'));
        }

        $this->assertSame(0, Order::query()->withoutGlobalScopes()->count());
    }

    public function test_order_of_another_branch_returns_404(): void
    {
        $order = Order::factory()->create();

        $this->actingAs(User::factory()->admin()->forBranch(Branch::factory()->create())->create());

        $this->get(route('admin.pesanan.show', $order))->assertNotFound();
    }
}
