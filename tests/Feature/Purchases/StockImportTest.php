<?php

namespace Tests\Feature\Purchases;

use App\Modules\Inventory\Enums\StockMovementType;
use App\Modules\Inventory\Models\DeviceModel;
use App\Modules\Inventory\Models\SparePart;
use App\Modules\Inventory\Models\SparePartCategory;
use App\Modules\Inventory\Models\StockBalance;
use App\Modules\Inventory\Models\StockMovement;
use App\Modules\Purchases\Models\Purchase;
use App\Modules\Purchases\Models\Supplier;
use App\Modules\Users\Models\User;
use App\Support\Audit\AuditLog;
use App\Support\Branches\Branch;
use App\Support\Branches\StaffBranchScope;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Reader\XLSX\Reader;
use OpenSpout\Writer\XLSX\Writer;
use Tests\TestCase;

/**
 * Slice 13B — import stok dari .xlsx/.csv: unggah → pratinjau → simpan.
 * 1a tipe HP baru dibuat, 2a sparepart baru dibuat, 3a ada error = tidak bisa simpan, 4b xlsx + csv.
 */
class StockImportTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->admin = User::factory()->admin()->create();
        $this->actingAs($this->admin);
    }

    private function csv(string $content, string $name = 'stok.csv'): UploadedFile
    {
        return UploadedFile::fake()->createWithContent($name, $content);
    }

    /** @param list<list<mixed>> $rows */
    private function xlsx(array $rows): UploadedFile
    {
        $path = sys_get_temp_dir().DIRECTORY_SEPARATOR.Str::uuid().'.xlsx';
        $writer = new Writer;
        $writer->openToFile($path);
        foreach ($rows as $row) {
            $writer->addRow(Row::fromValues($row));
        }
        $writer->close();

        return new UploadedFile($path, 'barang-datang.xlsx', null, null, true);
    }

    private function upload(UploadedFile $file, array $extra = [], string $prefix = 'admin.'): TestResponse
    {
        return $this->post(route($prefix.'sparepart.import.upload', $extra['_route'] ?? []), ['file' => $file] + array_diff_key($extra, ['_route' => 1]) + ['mode' => 'stok_awal']);
    }

    private function tokenFrom(TestResponse $response): string
    {
        preg_match('#/import/([0-9a-f-]{36})#', (string) $response->headers->get('Location'), $m);
        $this->assertNotEmpty($m, 'Tidak diarahkan ke pratinjau: '.$response->headers->get('Location'));

        return $m[1];
    }

    private function balance(SparePart $part, int $branchId = 1): ?StockBalance
    {
        return StockBalance::query()->withoutGlobalScope(StaffBranchScope::class)
            ->where('branch_id', $branchId)->where('spare_part_id', $part->id)->first();
    }

    public function test_template_is_a_real_xlsx_with_headers(): void
    {
        $this->get(route('admin.sparepart'))->assertSee('data-import-link', false);
        $this->get(route('admin.sparepart.import'))->assertOk()->assertSee('data-import-template', false);

        $response = $this->get(route('admin.sparepart.import.template'))->assertOk();
        $file = $response->baseResponse->getFile()->getPathname();
        copy($file, $copy = sys_get_temp_dir().DIRECTORY_SEPARATOR.Str::uuid().'.xlsx');

        $reader = new Reader;
        $reader->open($copy);
        $sheets = [];
        foreach ($reader->getSheetIterator() as $sheet) {
            $rows = [];
            foreach ($sheet->getRowIterator() as $row) {
                $rows[] = $row->toArray();
            }
            $sheets[$sheet->getName()] = $rows;
        }
        $reader->close();

        $this->assertSame(['Data', 'Petunjuk'], array_keys($sheets));
        $this->assertSame(['Nama barang', 'Kategori', 'Merek/Kualitas', 'Tipe HP cocok', 'SKU', 'Stok min', 'Harga modal', 'Jumlah', 'Harga pasang', 'Harga pasang terendah', 'Harga toko'], $sheets['Data'][0]);
        $this->assertCount(1, $sheets['Data']); // tanpa contoh di sheet Data
        $this->assertContains('Tombol Dalam', array_column($sheets['Petunjuk'], 0));
    }

    public function test_initial_stock_from_semicolon_csv_creates_parts_models_and_skips_stocked(): void
    {
        $lcd = SparePartCategory::query()->where('name', 'LCD/Layar')->value('id');
        $existing = SparePart::query()->create(['spare_part_category_id' => $lcd, 'name' => 'LCD iPhone 11 · Original', 'variant' => 'Original']);
        $this->post(route('admin.sparepart.stok', $existing), ['type' => 'stok_awal', 'quantity' => 1, 'submission_token' => (string) Str::uuid()]);
        DeviceModel::query()->create(['brand' => 'iPhone', 'name' => '11']);

        // Excel Indonesia: titik koma, ANSI (Windows-1252), harga bertitik.
        $csv = "Nama barang;Kategori;Merek/Kualitas;Tipe HP cocok;SKU;Stok min;Harga modal;Jumlah\r\n"
            ."LCD iPhone 11;lcd/layar;GX Incell;iphone 11, iPhone 11 Pro;LCD-GX11;;Rp 350.000;3\r\n"
            ."LCD iPhone 11;LCD/Layar;Original;;;;400000;2\r\n"
            ."Antigores 9D;Aksesoris;;Samsung A15;;5;8000;20\r\n"
            ."Flexible Power A15;Tombol Dalam;;;;;;\r\n"
            .mb_convert_encoding("Baterai iPhone 11 \u{2013} Vizz;Baterai;;;;;120000;0\r\n", 'Windows-1252', 'UTF-8');

        $response = $this->upload($this->csv($csv));
        $token = $this->tokenFrom($response);
        $this->assertSame(0, SparePart::query()->count() - 1, 'pratinjau belum menyimpan apa pun');

        $this->get(route('admin.sparepart.import.preview', $token))->assertOk()
            ->assertSee('data-import-errors="0"', false)
            ->assertSee('data-import-confirm', false)
            ->assertSee('LCD iPhone 11 · GX Incell')
            ->assertSee('Dilewati (sudah ada stok)')
            ->assertSee('baru: iPhone 11 Pro');

        $this->post(route('admin.sparepart.import.store', $token))->assertRedirect(route('admin.sparepart'))
            ->assertSessionHas('status', fn (string $s) => str_contains($s, '4 sparepart baru') && str_contains($s, '1 dilewati'));

        $gx = SparePart::query()->where('name', 'LCD iPhone 11 · GX Incell')->sole();
        $this->assertSame(['GX Incell', 'LCD-GX11', 2], [$gx->variant, $gx->sku, $gx->min_stock]);
        $this->assertEqualsCanonicalizing(['iPhone 11', 'iPhone 11 Pro'], $gx->deviceModels->map->label()->all());
        $this->assertSame([3, 350000], [$this->balance($gx)->available, $this->balance($gx)->last_cost]);
        $this->assertSame(1, $this->balance($existing)->available, 'sudah punya stok → dilewati');
        $this->assertSame(5, SparePart::query()->where('name', 'Antigores 9D')->value('min_stock'));
        $this->assertNull($this->balance(SparePart::query()->where('name', 'Flexible Power A15')->sole()), 'katalog saja');
        $this->assertTrue(SparePart::query()->where('name', "Baterai iPhone 11 \u{2013} Vizz")->exists(), 'ANSI terbaca');
        $this->assertSame(1, DeviceModel::query()->where('brand', 'iPhone')->where('name', '11')->count());
        $this->assertSame(3, StockMovement::query()->where('type', StockMovementType::StokAwal)->count());
        $this->assertTrue(AuditLog::query()->where('action', 'inventory.imported')->exists());

        // Kirim ulang (klik ganda / tombol back) tidak menggandakan stok.
        $this->post(route('admin.sparepart.import.store', $token))->assertRedirect(route('admin.sparepart.import'));
        $this->assertSame(3, $this->balance($gx->fresh())->available);
    }

    public function test_any_row_error_blocks_saving(): void
    {
        SparePart::query()->create(['spare_part_category_id' => 1, 'name' => 'Lama', 'sku' => 'SKU-1']);
        $csv = "Nama barang,Kategori,Merek/Kualitas,Tipe HP cocok,SKU,Stok min,Harga modal,Jumlah\n"
            ."Baterai A,Baterai,,,,,100000,2\n"
            ."Baterai A,Baterai,,,,,100000,2\n"            // dobel
            ."LCD X,Layar HP,,,,,,\n"                      // kategori salah
            ."Konektor Y,Konektor Cas,,Oppo,,,,\n"         // tipe HP tanpa merek+tipe
            ."Speaker Z,Speaker/Mic,,,SKU-1,abc,,3\n";    // SKU dipakai, stok min salah, harga kosong

        $token = $this->tokenFrom($this->upload($this->csv($csv)));
        $this->get(route('admin.sparepart.import.preview', $token))->assertOk()
            ->assertSee('data-import-errors="4"', false)
            ->assertDontSee('data-import-confirm', false)
            ->assertSee('Dobel dengan baris 2')
            ->assertSee('Kategori &quot;Layar HP&quot; tidak ada', false)
            ->assertSee('harus merek + tipe')
            ->assertSee('sudah dipakai sparepart lain')
            ->assertSee('Harga modal wajib diisi bila ada stok awal');

        $this->post(route('admin.sparepart.import.store', $token))->assertSessionHasErrors('file');
        $this->assertSame(1, SparePart::query()->count());
    }

    public function test_bad_files_are_rejected_with_a_clear_message(): void
    {
        $this->from(route('admin.sparepart.import'))->upload($this->csv("Barang,Stok\nA,1\n"))
            ->assertRedirect(route('admin.sparepart.import'))->assertSessionHasErrors(['file' => 'Kolom wajib tidak ditemukan: Nama barang, Kategori. Pakai template yang disediakan.']);
        $this->upload($this->csv("Nama barang,Kategori\n"))->assertSessionHasErrors(['file' => 'Belum ada baris data di bawah judul kolom.']);
        $this->upload(UploadedFile::fake()->create('foto.jpg', 10))->assertSessionHasErrors('file');
        $this->upload($this->csv('bukan zip', 'rusak.xlsx'))->assertSessionHasErrors(['file' => 'File tidak bisa dibaca. Pastikan formatnya .xlsx atau .csv dari template.']);
        $this->upload($this->csv("Nama barang,Kategori\nA,Baterai\n"), ['mode' => 'barang_datang', 'purchased_on' => ''])->assertSessionHasErrors('purchased_on');
    }

    public function test_owner_imports_arrivals_as_a_dated_purchase_for_the_chosen_store(): void
    {
        $serpong = Branch::factory()->create(['code' => 'NS02', 'name' => 'Nayla Service – Serpong']);
        $owner = User::factory()->owner()->create();
        $this->actingAs($owner);
        $supplier = Supplier::query()->create(['name' => 'Toko Part Jaya']);
        $battery = SparePart::query()->create(['spare_part_category_id' => SparePartCategory::query()->where('name', 'Baterai')->value('id'), 'name' => 'Baterai iPhone 11']);

        $file = $this->xlsx([
            ['Nama barang', 'Kategori', 'Merek/Kualitas', 'Tipe HP cocok', 'SKU', 'Stok min', 'Harga modal', 'Jumlah'],
            ['Baterai iPhone 11', 'Baterai', null, null, null, null, 125000, 6],
            ['LCD Samsung A15', 'LCD/Layar', 'Original', 'Samsung A15', 12345, 3, 275000.0, 2],
        ]);
        $response = $this->post(route('owner.toko.sparepart.import.upload', ['branch' => 'NS02']), [
            'file' => $file, 'mode' => 'barang_datang', 'purchased_on' => now('Asia/Jakarta')->subDay()->toDateString(),
            'supplier_id' => $supplier->id, 'supplier_invoice' => 'INV-77',
        ]);
        $token = $this->tokenFrom($response);
        $this->assertStringContainsString('/owner/toko/NS02/sparepart/import/', (string) $response->headers->get('Location'));

        // Pratinjau hanya untuk pengunggah & toko yang sama.
        $this->get(route('owner.toko.sparepart.import.preview', ['branch' => 'NS01', 'token' => $token]))
            ->assertRedirect(route('owner.toko.sparepart.import', ['branch' => 'NS01']));
        $this->get(route('owner.toko.sparepart.import.preview', ['branch' => 'NS02', 'token' => $token]))->assertOk()
            ->assertSee('Toko Part Jaya')->assertSee('INV-77')->assertSee('Rp 1.300.000');

        $this->post(route('owner.toko.sparepart.import.store', ['branch' => 'NS02', 'token' => $token]))->assertRedirect();

        $purchase = Purchase::query()->withoutGlobalScope(StaffBranchScope::class)->sole();
        $this->assertSame([$serpong->id, $owner->id, $supplier->id, 'INV-77', 1300000], [
            (int) $purchase->branch_id, (int) $purchase->created_by, (int) $purchase->supplier_id, $purchase->supplier_invoice, (int) $purchase->total,
        ]);
        $this->assertSame(now('Asia/Jakarta')->subDay()->toDateString(), $purchase->purchased_on->toDateString());
        $this->assertSame(6, $this->balance($battery, $serpong->id)->available);
        $lcd = SparePart::query()->where('name', 'LCD Samsung A15 · Original')->sole();
        $this->assertSame(['12345', 3], [$lcd->sku, $lcd->min_stock]);
        $this->assertSame([2, 275000], [$this->balance($lcd, $serpong->id)->available, $this->balance($lcd, $serpong->id)->last_cost]);
        $this->assertNull($this->balance($battery, 1), 'stok ITC tidak berubah');
    }

    public function test_only_staff_admin_or_owner_can_import(): void
    {
        $this->actingAs(User::factory()->teknisi()->create());
        $this->get(route('admin.sparepart.import'))->assertForbidden();
        $this->post(route('admin.sparepart.import.upload'), [])->assertForbidden();
    }
}
