<?php

namespace Tests\Feature\Support;

use App\Modules\Users\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Tests\TestCase;

/**
 * Data master laptop -> server baru (deploy): katalog ikut, transaksi/akun tidak; import hanya ke
 * database yang belum dipakai; cabang baru masuk nonaktif.
 */
class MasterDataTransferTest extends TestCase
{
    use RefreshDatabase;

    private string $file;

    protected function setUp(): void
    {
        parent::setUp();
        $this->file = storage_path('framework/testing/master-'.uniqid().'.json');
        File::ensureDirectoryExists(dirname($this->file));
        $this->beforeApplicationDestroyed(fn () => File::delete($this->file));
    }

    private function seedCatalog(): int
    {
        $user = User::factory()->create();
        $category = DB::table('spare_part_categories')->insertGetId(['name' => 'Kategori Uji', 'warranty_days' => 14, 'is_active' => true, 'created_at' => now(), 'updated_at' => now()]);
        $model = DB::table('device_models')->insertGetId(['brand' => 'Apple', 'name' => 'iPhone Uji', 'is_active' => true, 'created_at' => now(), 'updated_at' => now()]);
        $part = DB::table('spare_parts')->insertGetId([
            'spare_part_category_id' => $category, 'name' => 'LCD iPhone Uji', 'variant' => 'OLED', 'sku' => null,
            'min_stock' => 2, 'cost_price' => 350000, 'shop_price' => 450000, 'install_price' => 550000,
            'install_price_min' => 500000, 'prices_updated_at' => now(), 'prices_updated_by' => $user->id,
            'is_active' => true, 'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('spare_part_device_model')->insert(['spare_part_id' => $part, 'device_model_id' => $model]);
        DB::table('service_categories')->insert(['name' => 'Layanan Uji', 'is_active' => true, 'created_at' => now(), 'updated_at' => now()]);
        DB::table('branches')->insert(['code' => 'NS09', 'name' => 'Cabang Uji', 'address' => 'Jl. Uji 1', 'is_active' => true, 'sells_parts' => true, 'created_at' => now(), 'updated_at' => now()]);

        return $part;
    }

    private function wipeToFreshServer(): void
    {
        DB::table('spare_part_device_model')->delete();
        DB::table('spare_parts')->delete();
        DB::table('device_models')->delete();
        DB::table('spare_part_categories')->delete();
        DB::table('service_categories')->delete();
        DB::table('branches')->where('code', 'NS09')->delete();
        // Kategori bawaan migration di server baru: harus diganti isi file.
        DB::table('service_categories')->insert(['name' => 'Bawaan Server', 'is_active' => true, 'created_at' => now(), 'updated_at' => now()]);
    }

    public function test_export_then_import_moves_catalog_with_prices_but_not_accounts(): void
    {
        $part = $this->seedCatalog();
        $before = [
            'service_categories' => DB::table('service_categories')->count(),
            'spare_part_categories' => DB::table('spare_part_categories')->count(),
        ];
        $ns01 = (array) DB::table('branches')->where('code', 'NS01')->first();

        $this->artisan('nayla:master-export', ['file' => $this->file])->expectsOutputToContain('Data master disimpan')->assertSuccessful();
        $this->assertStringNotContainsString('prices_updated_by', (string) file_get_contents($this->file));
        $this->assertStringNotContainsString('password', (string) file_get_contents($this->file));

        $this->wipeToFreshServer();

        $this->artisan('nayla:master-import', ['file' => $this->file, '--force' => true])
            ->expectsOutputToContain('Cabang ditambah (nonaktif): NS09')
            ->assertSuccessful();

        $row = DB::table('spare_parts')->find($part);
        $this->assertSame('LCD iPhone Uji', $row->name);
        $this->assertSame(350000, (int) $row->cost_price);
        $this->assertSame(550000, (int) $row->install_price);
        $this->assertNull($row->prices_updated_by);
        $this->assertTrue(DB::table('spare_part_device_model')->where('spare_part_id', $part)->exists());
        $this->assertSame($before['service_categories'], DB::table('service_categories')->count());
        $this->assertSame($before['spare_part_categories'], DB::table('spare_part_categories')->count());
        $this->assertFalse(DB::table('service_categories')->where('name', 'Bawaan Server')->exists());

        $this->assertFalse((bool) DB::table('branches')->where('code', 'NS09')->value('is_active'));
        $this->assertSame('Jl. Uji 1', DB::table('branches')->where('code', 'NS09')->value('address'));
        $this->assertEquals($ns01, (array) DB::table('branches')->where('code', 'NS01')->first());

        // ID ikut file, jadi pesanan/sparepart baru melanjutkan nomor setelahnya.
        $next = DB::table('spare_parts')->insertGetId(['spare_part_category_id' => $row->spare_part_category_id, 'name' => 'Baru', 'min_stock' => 0, 'is_active' => true]);
        $this->assertGreaterThan($part, $next);
    }

    public function test_import_refuses_a_database_that_is_already_used(): void
    {
        $this->seedCatalog();
        $this->artisan('nayla:master-export', ['file' => $this->file])->assertSuccessful();
        $parts = DB::table('spare_parts')->count();

        $this->artisan('nayla:master-import', ['file' => $this->file, '--force' => true])
            ->expectsOutputToContain('Database ini sudah dipakai')
            ->assertFailed();

        $this->assertSame($parts, DB::table('spare_parts')->count());
    }

    public function test_import_rejects_edited_or_foreign_files(): void
    {
        $this->seedCatalog();
        $this->artisan('nayla:master-export', ['file' => $this->file])->assertSuccessful();
        $this->wipeToFreshServer();

        File::put($this->file, str_replace('LCD iPhone Uji', 'LCD Palsu', (string) file_get_contents($this->file)));
        $this->artisan('nayla:master-import', ['file' => $this->file, '--force' => true])
            ->expectsOutputToContain('sha256 tidak cocok')
            ->assertFailed();

        File::put($this->file, '{"hello":"world"}');
        $this->artisan('nayla:master-import', ['file' => $this->file, '--force' => true])
            ->expectsOutputToContain('bukan file data master')
            ->assertFailed();

        $this->assertSame(0, DB::table('spare_parts')->count());
        $this->assertTrue(DB::table('service_categories')->where('name', 'Bawaan Server')->exists());
    }
}
