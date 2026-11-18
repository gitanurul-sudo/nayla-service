<?php

namespace Tests\Feature\Orders;

use App\Modules\Orders\Controllers\ServiceCategoryController;
use App\Modules\Orders\Models\ServiceCategory;
use App\Modules\Orders\OrdersServiceProvider;
use App\Modules\Orders\Requests\SaveServiceCategoryRequest;
use App\Modules\Users\Models\User;
use App\Providers\AppServiceProvider;
use App\Support\Branches\BelongsToBranch;
use App\Support\Branches\Branch;
use Illuminate\Database\QueryException;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use PDOException;
use PHPUnit\Framework\Attributes\DataProvider;
use ReflectionClassConstant;
use Tests\TestCase;
use Tests\Unit\Architecture\BranchIsolationArchitectureTest;
use Tests\Unit\Architecture\ModuleDependencyTest;

/**
 * Fase 3.2.2 — Kategori layanan (SRS §14.4.1, DEC-25; D6/D7/D12, AR-3, T2, T3, AC-20).
 * Data global, khusus Admin, tanpa hapus: kategori dinonaktifkan.
 */
class ServiceCategoryManagementTest extends TestCase
{
    use RefreshDatabase;

    private function admin(): User
    {
        return User::factory()->admin()->create();
    }

    // ---------------------------------------------------------------- struktur

    public function test_table_has_expected_columns_without_branch_id(): void
    {
        $this->assertTrue(Schema::hasTable('service_categories'));
        $this->assertSame(
            ['id', 'name', 'is_active', 'created_at', 'updated_at'],
            Schema::getColumnListing('service_categories'),
        );
        $this->assertFalse(Schema::hasColumn('service_categories', 'branch_id'));
        $this->assertFalse(Schema::hasColumn('service_categories', 'deleted_at'));

        $columns = collect(Schema::getColumns('service_categories'))->keyBy('name');
        $this->assertSame('varchar(100)', $columns['name']['type']);
        $this->assertFalse($columns['name']['nullable']);
    }

    public function test_name_has_unique_index(): void
    {
        $unique = collect(Schema::getIndexes('service_categories'))
            ->first(fn (array $index) => $index['columns'] === ['name'] && $index['unique']);

        $this->assertNotNull($unique, 'service_categories.name wajib UNIQUE.');
    }

    public function test_database_rejects_duplicate_name(): void
    {
        DB::table('service_categories')->insert(['name' => 'Ganti Layar', 'is_active' => false]);

        $this->expectException(QueryException::class);

        DB::table('service_categories')->insert(['name' => 'Ganti Layar', 'is_active' => true]);
    }

    public function test_new_category_is_active_by_default_at_database_and_model_level(): void
    {
        DB::table('service_categories')->insert(['name' => 'Lewat DB']);
        $this->assertSame(1, (int) DB::table('service_categories')->where('name', 'Lewat DB')->value('is_active'));

        $category = ServiceCategory::query()->create(['name' => 'Lewat Model']);
        $this->assertTrue($category->is_active);
        $this->assertTrue($category->refresh()->is_active);
    }

    public function test_model_is_global_and_status_is_not_mass_assignable(): void
    {
        $this->assertNotContains(BelongsToBranch::class, class_uses_recursive(ServiceCategory::class));
        $this->assertSame([], (new ServiceCategory)->getGlobalScopes());
        $this->assertSame(['name'], (new ServiceCategory)->getFillable());
    }

    public function test_catalog_may_be_empty(): void
    {
        $this->assertSame(0, ServiceCategory::query()->count(), 'Tidak ada seed kategori awal.');

        $this->actingAs($this->admin())
            ->get(route('admin.kategori-layanan'))
            ->assertOk()
            ->assertSee('Belum ada kategori layanan');
    }

    // ---------------------------------------------------------------- CRUD Admin

    public function test_admin_can_view_list_with_active_and_inactive_categories(): void
    {
        ServiceCategory::factory()->create(['name' => 'Ganti Baterai']);
        ServiceCategory::factory()->inactive()->create(['name' => 'Servis Lama']);

        $this->actingAs($this->admin())
            ->get(route('admin.kategori-layanan'))
            ->assertOk()
            ->assertViewIs('admin.kategori-layanan.index')
            ->assertSeeInOrder(['Ganti Baterai', 'Aktif', 'Servis Lama', 'Nonaktif']);
    }

    public function test_admin_can_open_create_form(): void
    {
        $this->actingAs($this->admin())
            ->get(route('admin.kategori-layanan.create'))
            ->assertOk()
            ->assertViewIs('admin.kategori-layanan.form');
    }

    public function test_admin_can_add_category_which_is_active(): void
    {
        $this->actingAs($this->admin())
            ->post(route('admin.kategori-layanan.store'), ['name' => '  Ganti   Layar  '])
            ->assertRedirect(route('admin.kategori-layanan'))
            ->assertSessionHas('status');

        $category = ServiceCategory::query()->sole();
        $this->assertSame('Ganti Layar', $category->name);
        $this->assertTrue($category->is_active);
    }

    public function test_admin_cannot_set_status_through_create_or_update_input(): void
    {
        $admin = $this->admin();

        $this->actingAs($admin)
            ->post(route('admin.kategori-layanan.store'), ['name' => 'Ganti Layar', 'is_active' => '0'])
            ->assertSessionHasNoErrors();

        $category = ServiceCategory::query()->sole();
        $this->assertTrue($category->is_active);

        $this->actingAs($admin)
            ->put(route('admin.kategori-layanan.update', $category), ['name' => 'Ganti Layar', 'is_active' => '0'])
            ->assertSessionHasNoErrors();

        $this->assertTrue($category->refresh()->is_active);
    }

    public function test_admin_can_edit_category_name(): void
    {
        $category = ServiceCategory::factory()->create(['name' => 'Nama Lama']);
        $admin = $this->admin();

        $this->actingAs($admin)
            ->get(route('admin.kategori-layanan.edit', $category))
            ->assertOk()
            ->assertSee('Nama Lama');

        $this->actingAs($admin)
            ->put(route('admin.kategori-layanan.update', $category), ['name' => 'Nama Baru'])
            ->assertRedirect(route('admin.kategori-layanan'));

        $this->assertSame('Nama Baru', $category->refresh()->name);
    }

    public function test_saving_unchanged_name_is_not_a_duplicate(): void
    {
        $category = ServiceCategory::factory()->create(['name' => 'Ganti Layar']);

        $this->actingAs($this->admin())
            ->put(route('admin.kategori-layanan.update', $category), ['name' => 'Ganti Layar'])
            ->assertSessionHasNoErrors();
    }

    public function test_admin_can_deactivate_and_reactivate_category(): void
    {
        $category = ServiceCategory::factory()->create(['name' => 'Ganti Layar']);
        $admin = $this->admin();

        $this->actingAs($admin)
            ->patch(route('admin.kategori-layanan.deactivate', $category))
            ->assertRedirect(route('admin.kategori-layanan'))
            ->assertSessionHas('status');

        $this->assertFalse($category->refresh()->is_active);

        $this->actingAs($admin)
            ->patch(route('admin.kategori-layanan.activate', $category))
            ->assertRedirect(route('admin.kategori-layanan'));

        $this->assertTrue($category->refresh()->is_active);
    }

    public function test_inactive_category_stays_stored_and_editable(): void
    {
        $category = ServiceCategory::factory()->create(['name' => 'Servis Lama']);
        $admin = $this->admin();

        $this->actingAs($admin)->patch(route('admin.kategori-layanan.deactivate', $category));

        $this->assertModelExists($category);
        $this->assertSame(1, ServiceCategory::query()->count());
        $this->assertSame(0, ServiceCategory::query()->active()->count());

        $this->actingAs($admin)
            ->get(route('admin.kategori-layanan'))
            ->assertSee('Servis Lama')
            ->assertSee('Nonaktif');

        $this->actingAs($admin)
            ->put(route('admin.kategori-layanan.update', $category), ['name' => 'Servis Lama (arsip)'])
            ->assertSessionHasNoErrors();

        $category->refresh();
        $this->assertSame('Servis Lama (arsip)', $category->name);
        $this->assertFalse($category->is_active, 'Edit nama tidak mengubah status.');
    }

    public function test_category_cannot_be_deleted_via_http(): void
    {
        $category = ServiceCategory::factory()->create();

        $this->actingAs($this->admin())
            ->delete('/admin/kategori-layanan/'.$category->id)
            ->assertStatus(405);

        $this->assertModelExists($category);
    }

    public function test_categories_are_global_across_branches(): void
    {
        $category = ServiceCategory::factory()->create(['name' => 'Kategori Global']);
        $otherAdmin = User::factory()->admin()->forBranch(Branch::factory()->create())->create();

        foreach ([$this->admin(), $otherAdmin] as $admin) {
            $this->actingAs($admin)
                ->get(route('admin.kategori-layanan'))
                ->assertOk()
                ->assertSee('Kategori Global');
        }

        $this->actingAs($otherAdmin)
            ->patch(route('admin.kategori-layanan.deactivate', $category))
            ->assertRedirect();

        $this->assertFalse($category->refresh()->is_active);
    }

    // ---------------------------------------------------------------- validasi

    /**
     * @return array<string, array{mixed}>
     */
    public static function invalidNames(): array
    {
        return [
            'kosong' => [''],
            'hanya spasi' => ['   '],
            'terlalu panjang' => [str_repeat('a', 101)],
            'array' => [['x']],
        ];
    }

    #[DataProvider('invalidNames')]
    public function test_invalid_name_is_rejected(mixed $name): void
    {
        $this->actingAs($this->admin())
            ->from(route('admin.kategori-layanan.create'))
            ->post(route('admin.kategori-layanan.store'), ['name' => $name])
            ->assertRedirect(route('admin.kategori-layanan.create'))
            ->assertSessionHasErrors('name');

        $this->assertSame(0, ServiceCategory::query()->count());
    }

    public function test_name_of_100_characters_is_accepted(): void
    {
        $this->actingAs($this->admin())
            ->post(route('admin.kategori-layanan.store'), ['name' => str_repeat('a', 100)])
            ->assertSessionHasNoErrors();

        $this->assertSame(1, ServiceCategory::query()->count());
    }

    public function test_duplicate_name_is_rejected_on_create(): void
    {
        ServiceCategory::factory()->create(['name' => 'Ganti Layar']);

        $this->actingAs($this->admin())
            ->post(route('admin.kategori-layanan.store'), ['name' => ' Ganti  Layar '])
            ->assertSessionHasErrors('name');

        $this->assertSame(1, ServiceCategory::query()->count());
    }

    public function test_duplicate_of_inactive_category_is_rejected_on_create(): void
    {
        ServiceCategory::factory()->inactive()->create(['name' => 'Servis Lama']);

        $this->actingAs($this->admin())
            ->post(route('admin.kategori-layanan.store'), ['name' => 'Servis Lama'])
            ->assertSessionHasErrors(['name' => 'Nama kategori sudah dipakai (termasuk kategori nonaktif). Aktifkan kembali kategori tersebut bila diperlukan.']);

        $this->assertSame(1, ServiceCategory::query()->count());
    }

    public function test_duplicate_name_is_rejected_on_update_including_inactive(): void
    {
        ServiceCategory::factory()->inactive()->create(['name' => 'Servis Lama']);
        $category = ServiceCategory::factory()->create(['name' => 'Ganti Layar']);

        $this->actingAs($this->admin())
            ->put(route('admin.kategori-layanan.update', $category), ['name' => 'Servis Lama'])
            ->assertSessionHasErrors('name');

        $this->assertSame('Ganti Layar', $category->refresh()->name);
    }

    // ---------------------------------------------------------------- race condition (C2)
    //
    // SIMULASI, bukan uji concurrency dua transaksi/koneksi nyata. Event model
    // `creating`/`updating` berjalan SETELAH FormRequest lolos validasi unique dan
    // SEBELUM query INSERT/UPDATE dikirim. Di titik itu test menyisipkan baris dengan
    // nama yang sama lewat query builder (tanpa event model), meniru Admin lain yang
    // menyimpan lebih dulu. Yang diuji: UNIQUE di database menolak, dan controller
    // mengubah penolakan itu menjadi error validasi, bukan HTTP 500.

    public function test_duplicate_inserted_after_validation_on_store_becomes_validation_error(): void
    {
        ServiceCategory::creating(function (): void {
            DB::table('service_categories')->insert(['name' => 'Ganti Layar']);
        });

        $this->actingAs($this->admin())
            ->from(route('admin.kategori-layanan.create'))
            ->post(route('admin.kategori-layanan.store'), ['name' => 'Ganti Layar'])
            ->assertRedirect(route('admin.kategori-layanan.create'))
            ->assertSessionHasErrors(['name' => SaveServiceCategoryRequest::DUPLICATE_NAME_MESSAGE])
            ->assertSessionHasInput('name', 'Ganti Layar');

        $this->assertSame(1, ServiceCategory::query()->count());
    }

    public function test_duplicate_inserted_after_validation_on_update_becomes_validation_error(): void
    {
        $category = ServiceCategory::factory()->create(['name' => 'Nama Lama']);

        ServiceCategory::updating(function (): void {
            DB::table('service_categories')->insert(['name' => 'Nama Baru']);
        });

        $edit = route('admin.kategori-layanan.edit', $category);

        $this->actingAs($this->admin())
            ->from($edit)
            ->put(route('admin.kategori-layanan.update', $category), ['name' => 'Nama Baru'])
            ->assertRedirect($edit)
            ->assertSessionHasErrors(['name' => SaveServiceCategoryRequest::DUPLICATE_NAME_MESSAGE]);

        $this->assertSame('Nama Lama', $category->refresh()->name);
        $this->assertSame(2, ServiceCategory::query()->count());
    }

    public function test_unrelated_unique_violation_is_not_swallowed(): void
    {
        // Pelanggaran UNIQUE milik constraint lain wajib dilempar ulang apa adanya.
        $unrelated = new UniqueConstraintViolationException(
            'mysql',
            'insert into other_table ...',
            [],
            new PDOException("SQLSTATE[23000]: Integrity constraint violation: 1062 Duplicate entry 'x' for key 'other_table.other_table_code_unique'"),
        );

        ServiceCategory::creating(function () use ($unrelated): void {
            throw $unrelated;
        });

        $this->withoutExceptionHandling();

        try {
            $this->actingAs($this->admin())
                ->post(route('admin.kategori-layanan.store'), ['name' => 'Ganti Layar']);
            $this->fail('Pelanggaran constraint lain wajib dilempar ulang.');
        } catch (UniqueConstraintViolationException $exception) {
            $this->assertSame($unrelated, $exception);
        }

        $this->assertSame(0, ServiceCategory::query()->count());
    }

    public function test_other_database_errors_are_not_swallowed(): void
    {
        // Error database selain UNIQUE (di sini tabel tidak ada) tidak ditangkap sama sekali.
        ServiceCategory::creating(function (): void {
            DB::statement('SELECT * FROM tabel_yang_tidak_ada');
        });

        $this->withoutExceptionHandling();
        $this->expectException(QueryException::class);

        $this->actingAs($this->admin())
            ->post(route('admin.kategori-layanan.store'), ['name' => 'Ganti Layar']);
    }

    // ---------------------------------------------------------------- pagination (C3)

    public function test_out_of_range_page_redirects_to_last_page(): void
    {
        ServiceCategory::factory()->count(ServiceCategoryController::PER_PAGE + 1)->create();

        $this->actingAs($this->admin())
            ->get(route('admin.kategori-layanan', ['page' => 9]))
            ->assertRedirect(route('admin.kategori-layanan', ['page' => 2]));
    }

    public function test_last_page_shows_data_and_accurate_totals(): void
    {
        $count = ServiceCategoryController::PER_PAGE + 1;
        ServiceCategory::factory()->count($count)->create();
        ServiceCategory::query()->first()->deactivate();

        $this->actingAs($this->admin())
            ->get(route('admin.kategori-layanan', ['page' => 2]))
            ->assertOk()
            ->assertDontSee('Belum ada kategori layanan')
            ->assertSee("Menampilkan {$count}–{$count} dari {$count} kategori")
            ->assertSee('('.($count - 1).' aktif)')
            ->assertSee('Halaman 2 dari 2');
    }

    public function test_out_of_range_page_on_empty_catalog_shows_empty_state(): void
    {
        $this->actingAs($this->admin())
            ->get(route('admin.kategori-layanan', ['page' => 3]))
            ->assertOk()
            ->assertSee('Belum ada kategori layanan')
            ->assertSee('Menampilkan 0 kategori');
    }

    // ---------------------------------------------------------------- badge statis (C4)

    public function test_layout_has_no_static_order_count_badge(): void
    {
        $this->actingAs($this->admin())
            ->get(route('admin.kategori-layanan'))
            ->assertOk()
            ->assertDontSee('nav-count', false);
    }

    // ---------------------------------------------------------------- otorisasi

    /**
     * @return array<string, array{string, string}>
     */
    public static function endpoints(): array
    {
        return [
            'daftar' => ['GET', '/admin/kategori-layanan'],
            'form tambah' => ['GET', '/admin/kategori-layanan/tambah'],
            'simpan' => ['POST', '/admin/kategori-layanan'],
            'form edit' => ['GET', '/admin/kategori-layanan/{id}/edit'],
            'perbarui' => ['PUT', '/admin/kategori-layanan/{id}'],
            'aktifkan' => ['PATCH', '/admin/kategori-layanan/{id}/aktifkan'],
            'nonaktifkan' => ['PATCH', '/admin/kategori-layanan/{id}/nonaktifkan'],
        ];
    }

    #[DataProvider('endpoints')]
    public function test_teknisi_is_forbidden(string $method, string $uri): void
    {
        $category = ServiceCategory::factory()->create(['name' => 'Rahasia Kategori']);

        $response = $this->actingAs(User::factory()->teknisi()->create())
            ->call($method, str_replace('{id}', (string) $category->id, $uri), ['name' => 'Diubah Teknisi']);

        $response->assertForbidden();
        $this->assertStringNotContainsString('Rahasia Kategori', $response->getContent());
        $category->refresh();
        $this->assertSame('Rahasia Kategori', $category->name);
        $this->assertTrue($category->is_active);
        $this->assertSame(1, ServiceCategory::query()->count());
    }

    #[DataProvider('endpoints')]
    public function test_guest_is_redirected_to_login(string $method, string $uri): void
    {
        $category = ServiceCategory::factory()->create(['name' => 'Tetap']);

        $this->call($method, str_replace('{id}', (string) $category->id, $uri), ['name' => 'Diubah Tamu'])
            ->assertRedirect(route('login'));

        $category->refresh();
        $this->assertSame('Tetap', $category->name);
        $this->assertTrue($category->is_active);
        $this->assertSame(1, ServiceCategory::query()->count());
    }

    public function test_unknown_category_returns_404(): void
    {
        $this->actingAs($this->admin())->get('/admin/kategori-layanan/999999/edit')->assertNotFound();
    }

    public function test_sidebar_links_to_service_categories(): void
    {
        $this->actingAs($this->admin())
            ->get(route('admin.dashboard'))
            ->assertOk()
            ->assertSee('href="'.route('admin.kategori-layanan').'"', false);
    }

    // ---------------------------------------------------------------- T2 dan T3

    public function test_t2_service_categories_is_owned_by_orders_and_not_branch_scoped(): void
    {
        $owners = (new ReflectionClassConstant(ModuleDependencyTest::class, 'TABLE_OWNERS'))->getValue();
        $branchScoped = (new ReflectionClassConstant(BranchIsolationArchitectureTest::class, 'BRANCH_SCOPED_TABLES'))->getValue();

        $this->assertSame('Orders', $owners['service_categories'] ?? null);
        $this->assertNotContains('service_categories', $branchScoped);
    }

    public function test_t3_orders_service_provider_is_registered_once(): void
    {
        $providers = require base_path('bootstrap/providers.php');

        $this->assertSame(1, count(array_keys($providers, OrdersServiceProvider::class, true)));
        $this->assertContains(AppServiceProvider::class, $providers);
        $this->assertNotEmpty($this->app->getProviders(OrdersServiceProvider::class));
    }
}
