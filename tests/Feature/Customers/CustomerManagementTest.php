<?php

namespace Tests\Feature\Customers;

use App\Modules\Customers\Controllers\CustomerController;
use App\Modules\Customers\Models\Customer;
use App\Modules\Users\Models\User;
use App\Support\Branches\BelongsToBranch;
use App\Support\Branches\Branch;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Schema;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * Manajemen Pelanggan (Fase 3.1): data global lintas cabang, khusus Admin.
 */
class CustomerManagementTest extends TestCase
{
    use RefreshDatabase;

    private function admin(): User
    {
        return User::factory()->admin()->create();
    }

    public function test_admin_can_view_customer_list(): void
    {
        Customer::factory()->create(['name' => 'Dinda Aulia', 'phone' => '+6281234568890']);

        $this->actingAs($this->admin())
            ->get(route('admin.pelanggan'))
            ->assertOk()
            ->assertViewIs('admin.pelanggan')
            ->assertSee('Dinda Aulia')
            ->assertSee('081234568890')
            ->assertSee('Tambah Pelanggan');
    }

    public function test_admin_can_open_create_form(): void
    {
        $this->actingAs($this->admin())
            ->get(route('admin.pelanggan.create'))
            ->assertOk()
            ->assertViewIs('admin.pelanggan.form');
    }

    public function test_admin_can_add_customer(): void
    {
        $response = $this->actingAs($this->admin())->post(route('admin.pelanggan.store'), [
            'name' => '  Rafi   Maulana ',
            'phone' => '0813-9876 1122',
            'address' => 'Jl. Merdeka No. 1',
        ]);

        $customer = Customer::query()->sole();

        $response->assertRedirect(route('admin.pelanggan.show', $customer))
            ->assertSessionHas('status');

        $this->assertSame('Rafi Maulana', $customer->name);
        $this->assertSame('+6281398761122', $customer->phone);
        $this->assertSame('Jl. Merdeka No. 1', $customer->address);
    }

    public function test_address_is_optional(): void
    {
        $this->actingAs($this->admin())->post(route('admin.pelanggan.store'), [
            'name' => 'Kevin Wijaya',
            'phone' => '+62 857 1122 3344',
            'address' => '   ',
        ])->assertSessionHasNoErrors();

        $customer = Customer::query()->sole();
        $this->assertNull($customer->address);
        $this->assertSame('+6285711223344', $customer->phone);
    }

    public function test_admin_can_view_customer_detail(): void
    {
        $customer = Customer::factory()->create(['name' => 'Salsa Putri', 'address' => 'Bandung']);

        $this->actingAs($this->admin())
            ->get(route('admin.pelanggan.show', $customer))
            ->assertOk()
            ->assertViewIs('admin.pelanggan.detail')
            ->assertSee('Salsa Putri')
            ->assertSee('Bandung');
    }

    public function test_unknown_customer_returns_404(): void
    {
        $this->actingAs($this->admin())->get('/admin/pelanggan/999999')->assertNotFound();
    }

    public function test_admin_can_edit_customer(): void
    {
        $customer = Customer::factory()->create(['name' => 'Nama Lama', 'phone' => '+6281111111111']);
        $admin = $this->admin();

        $this->actingAs($admin)
            ->get(route('admin.pelanggan.edit', $customer))
            ->assertOk()
            ->assertSee('Nama Lama');

        $this->actingAs($admin)->put(route('admin.pelanggan.update', $customer), [
            'name' => 'Nama Baru',
            'phone' => '0822 2222 2222',
            'address' => 'Alamat baru',
        ])->assertRedirect(route('admin.pelanggan.show', $customer));

        $customer->refresh();
        $this->assertSame('Nama Baru', $customer->name);
        $this->assertSame('+6282222222222', $customer->phone);
        $this->assertSame('Alamat baru', $customer->address);
    }

    public function test_search_by_name(): void
    {
        Customer::factory()->create(['name' => 'Arga Pratama']);
        Customer::factory()->create(['name' => 'Budi Santoso']);

        $this->actingAs($this->admin())
            ->get(route('admin.pelanggan', ['q' => 'arga']))
            ->assertOk()
            ->assertSee('Arga Pratama')
            ->assertDontSee('Budi Santoso');
    }

    public function test_search_by_phone_ignores_formatting(): void
    {
        Customer::factory()->create(['name' => 'Arga Pratama', 'phone' => '+6281922334455']);
        Customer::factory()->create(['name' => 'Budi Santoso', 'phone' => '+6287700001111']);

        $this->actingAs($this->admin())
            ->get(route('admin.pelanggan', ['q' => '0819-2233']))
            ->assertOk()
            ->assertSee('Arga Pratama')
            ->assertDontSee('Budi Santoso');
    }

    public function test_search_treats_wildcards_literally(): void
    {
        Customer::factory()->create(['name' => 'Arga Pratama']);

        $this->actingAs($this->admin())
            ->get(route('admin.pelanggan', ['q' => '%']))
            ->assertOk()
            ->assertDontSee('Arga Pratama')
            ->assertSee('Pelanggan tidak ditemukan');
    }

    public function test_pagination(): void
    {
        $perPage = CustomerController::PER_PAGE;
        Customer::factory()->count($perPage + 3)->create();
        $admin = $this->admin();

        $first = $this->actingAs($admin)->get(route('admin.pelanggan'))->assertOk();
        $this->assertCount($perPage, $first->viewData('customers')->items());
        $first->assertSee('Halaman 1 dari 2');

        $second = $this->actingAs($admin)->get(route('admin.pelanggan', ['page' => 2]))->assertOk();
        $this->assertCount(3, $second->viewData('customers')->items());
    }

    public function test_pagination_keeps_search_keyword(): void
    {
        Customer::factory()->count(CustomerController::PER_PAGE + 1)->create(['name' => 'Keluarga Sari']);

        $response = $this->actingAs($this->admin())->get(route('admin.pelanggan', ['q' => 'Sari']));

        $this->assertStringContainsString('q=Sari', $response->viewData('customers')->nextPageUrl());
    }

    /**
     * @return array<string, array{array<string, mixed>, string}>
     */
    public static function invalidInput(): array
    {
        $valid = ['name' => 'Pelanggan Uji', 'phone' => '081234567890', 'address' => null];

        return [
            'nama kosong' => [['name' => ''] + $valid, 'name'],
            'nama terlalu pendek' => [['name' => 'A'] + $valid, 'name'],
            'nama terlalu panjang' => [['name' => str_repeat('a', 101)] + $valid, 'name'],
            'telepon kosong' => [['phone' => ''] + $valid, 'phone'],
            'telepon berisi huruf' => [['phone' => '0812abc4567'] + $valid, 'phone'],
            'telepon terlalu pendek' => [['phone' => '0812'] + $valid, 'phone'],
            'telepon terlalu panjang' => [['phone' => str_repeat('1', 21)] + $valid, 'phone'],
            'alamat terlalu panjang' => [['address' => str_repeat('a', 501)] + $valid, 'address'],
            'telepon hampir semua tanda hubung' => [['phone' => '0-------'] + $valid, 'phone'],
            'telepon kurang dari 8 digit' => [['phone' => '0812-34-6'] + $valid, 'phone'],
            'alamat berupa array' => [['address' => ['x']] + $valid, 'address'],
        ];
    }

    #[DataProvider('invalidInput')]
    public function test_validation_rejects_invalid_input(array $input, string $field): void
    {
        $this->actingAs($this->admin())
            ->from(route('admin.pelanggan.create'))
            ->post(route('admin.pelanggan.store'), $input)
            ->assertRedirect(route('admin.pelanggan.create'))
            ->assertSessionHasErrors($field);

        $this->assertSame(0, Customer::query()->count());
    }

    /**
     * @return array<string, array{string, string}>
     */
    public static function validPhones(): array
    {
        return [
            'tepat 8 digit' => ['08123456', '+628123456'],
            'spasi' => ['0812 3456 7890', '+6281234567890'],
            'tanda hubung' => ['0812-3456-7890', '+6281234567890'],
            'awalan + dengan spasi dan tanda hubung' => ['+62 812-3456-7890', '+6281234567890'],
        ];
    }

    #[DataProvider('validPhones')]
    public function test_valid_phone_formats_are_accepted(string $input, string $stored): void
    {
        $this->actingAs($this->admin())->post(route('admin.pelanggan.store'), [
            'name' => 'Pelanggan Uji',
            'phone' => $input,
        ])->assertSessionHasNoErrors();

        $this->assertSame($stored, Customer::query()->sole()->phone);
    }

    public function test_phone_with_too_few_digits_shows_indonesian_message(): void
    {
        $this->actingAs($this->admin())
            ->post(route('admin.pelanggan.store'), ['name' => 'Pelanggan Uji', 'phone' => '0-------'])
            ->assertSessionHasErrors(['phone' => 'Nomor telepon minimal 8 digit angka.']);

        $this->assertSame(0, Customer::query()->count());
    }

    public function test_null_address_is_accepted(): void
    {
        $this->actingAs($this->admin())->post(route('admin.pelanggan.store'), [
            'name' => 'Pelanggan Uji',
            'phone' => '081234567890',
            'address' => null,
        ])->assertSessionHasNoErrors();

        $this->assertNull(Customer::query()->sole()->address);
    }

    public function test_array_address_is_rejected_on_update(): void
    {
        $customer = Customer::factory()->create(['address' => 'Alamat Asli']);

        $this->actingAs($this->admin())
            ->put(route('admin.pelanggan.update', $customer), [
                'name' => 'Pelanggan Uji',
                'phone' => '081234567890',
                'address' => ['x'],
            ])
            ->assertSessionHasErrors('address');

        $this->assertSame('Alamat Asli', $customer->refresh()->address);
    }

    public function test_validation_on_update(): void
    {
        $customer = Customer::factory()->create(['name' => 'Tetap']);

        $this->actingAs($this->admin())
            ->put(route('admin.pelanggan.update', $customer), ['name' => '', 'phone' => 'x'])
            ->assertSessionHasErrors(['name', 'phone']);

        $this->assertSame('Tetap', $customer->refresh()->name);
    }

    public function test_two_customers_may_share_phone_number(): void
    {
        $admin = $this->admin();

        foreach (['Ibu Sari', 'Anak Sari'] as $name) {
            $this->actingAs($admin)->post(route('admin.pelanggan.store'), [
                'name' => $name,
                'phone' => '081200001111',
                // Profil kedua wajib dikonfirmasi (H3, Fase 3.2.1).
                'confirm_shared_phone' => '+6281200001111',
            ])->assertSessionHasNoErrors();
        }

        $this->assertSame(2, Customer::query()->where('phone', '+6281200001111')->count());
    }

    public function test_customer_cannot_be_deleted_via_http(): void
    {
        $customer = Customer::factory()->create();

        $this->actingAs($this->admin())
            ->delete('/admin/pelanggan/'.$customer->id)
            ->assertStatus(405);

        $this->assertModelExists($customer);
    }

    /**
     * @return array<string, array{string, string}>
     */
    public static function customerEndpoints(): array
    {
        return [
            'daftar' => ['GET', '/admin/pelanggan'],
            'form tambah' => ['GET', '/admin/pelanggan/tambah'],
            'simpan' => ['POST', '/admin/pelanggan'],
            'detail' => ['GET', '/admin/pelanggan/{id}'],
            'form edit' => ['GET', '/admin/pelanggan/{id}/edit'],
            'perbarui' => ['PUT', '/admin/pelanggan/{id}'],
        ];
    }

    #[DataProvider('customerEndpoints')]
    public function test_teknisi_is_forbidden_from_customer_directory(string $method, string $uri): void
    {
        $customer = Customer::factory()->create(['name' => 'Rahasia Pelanggan']);
        $payload = ['name' => 'Diubah Teknisi', 'phone' => '081234567890'];

        $response = $this->actingAs(User::factory()->teknisi()->create())
            ->call($method, str_replace('{id}', (string) $customer->id, $uri), $payload);

        $response->assertForbidden();
        $this->assertStringNotContainsString('Rahasia Pelanggan', $response->getContent());
        $this->assertSame(1, Customer::query()->count());
        $this->assertSame('Rahasia Pelanggan', $customer->refresh()->name);
    }

    #[DataProvider('customerEndpoints')]
    public function test_guest_is_redirected_to_login(string $method, string $uri): void
    {
        $customer = Customer::factory()->create();

        $this->call($method, str_replace('{id}', (string) $customer->id, $uri), ['name' => 'X', 'phone' => '081234567890'])
            ->assertRedirect(route('login'));

        $this->assertSame(1, Customer::query()->count());
    }

    public function test_customers_table_has_no_branch_id(): void
    {
        $this->assertTrue(Schema::hasTable('customers'));
        $this->assertFalse(Schema::hasColumn('customers', 'branch_id'));
        $this->assertSame(
            ['id', 'name', 'phone', 'address', 'created_at', 'updated_at'],
            Schema::getColumnListing('customers'),
        );
    }

    public function test_customer_model_is_not_branch_scoped(): void
    {
        $this->assertNotContains(BelongsToBranch::class, class_uses_recursive(Customer::class));
        $this->assertSame([], (new Customer)->getGlobalScopes());
        $this->assertNotContains('branch_id', (new Customer)->getFillable());
    }

    public function test_customers_are_global_across_branches(): void
    {
        $otherBranch = Branch::factory()->create();
        $customer = Customer::factory()->create(['name' => 'Pelanggan Global']);

        $ns01Admin = $this->admin();
        $otherAdmin = User::factory()->admin()->forBranch($otherBranch)->create();

        foreach ([$ns01Admin, $otherAdmin] as $admin) {
            $this->actingAs($admin)->get(route('admin.pelanggan'))->assertOk()->assertSee('Pelanggan Global');
            $this->actingAs($admin)->get(route('admin.pelanggan.show', $customer))->assertOk();
        }

        // Pelanggan yang dibuat Admin cabang lain tetap terlihat oleh Admin NS01.
        $this->actingAs($otherAdmin)->post(route('admin.pelanggan.store'), [
            'name' => 'Dari Cabang Lain',
            'phone' => '081299998888',
        ])->assertSessionHasNoErrors();

        $this->actingAs($ns01Admin)->get(route('admin.pelanggan'))->assertSee('Dari Cabang Lain');
    }

    public function test_sidebar_links_to_customer_management(): void
    {
        $this->actingAs($this->admin())
            ->get(route('admin.dashboard'))
            ->assertOk()
            ->assertSee('href="'.route('admin.pelanggan').'"', false);
    }
}
