<?php

namespace Tests\Feature\Inventory;

use App\Modules\Inventory\Models\SparePart;
use App\Modules\Inventory\Models\SparePartCategory;
use App\Modules\Inventory\Models\SparePartPriceChange;
use App\Modules\Inventory\PriceList\PriceListName;
use App\Modules\Inventory\PriceList\SupplierPriceListReader;
use App\Modules\Users\Models\User;
use App\Support\Branches\Branch;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Writer\XLSX\Writer;
use Tests\TestCase;

/**
 * CR-UJI-31 — update harga katalog dari Excel daftar harga supplier (format asli supplier):
 * kolom dicari dari judul, baris terhubung lewat price_list_key, pratinjau naik/turun/baru.
 */
class SupplierPriceListTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->admin = User::factory()->admin()->create();
        $this->actingAs($this->admin);
    }

    /** @param array<string, list<list<mixed>>> $sheets */
    private function xlsx(array $sheets): UploadedFile
    {
        $path = sys_get_temp_dir().DIRECTORY_SEPARATOR.Str::uuid().'.xlsx';
        $writer = new Writer;
        $writer->openToFile($path);
        $first = true;
        foreach ($sheets as $name => $rows) {
            if (! $first) {
                $writer->addNewSheetAndMakeItCurrent();
            }
            $first = false;
            $writer->getCurrentSheet()->setName($name);
            foreach ($rows as $row) {
                $writer->addRow(Row::fromValues($row));
            }
        }
        $writer->close();

        return new UploadedFile($path, 'NAYLA SPAREPART 12 DESEMBER 2026.xlsx', null, null, true);
    }

    private function key(string $sheet, string $full): string
    {
        return sha1($sheet.'|'.mb_strtolower($full));
    }

    private function part(string $category, string $name, ?string $variant, array $prices = [], ?string $keyFrom = null): SparePart
    {
        $part = new SparePart;
        $part->forceFill([
            'spare_part_category_id' => SparePartCategory::query()->where('name', $category)->value('id'),
            'name' => SparePart::composeName($name, $variant),
            'variant' => $variant,
            'price_list_key' => $keyFrom,
            'is_active' => true,
        ] + $prices)->save();

        return $part->refresh();
    }

    private function upload(UploadedFile $file, string $prefix = 'admin.', array $params = []): TestResponse
    {
        return $this->post(route($prefix.'sparepart.harga-supplier.upload', $params), ['file' => $file]);
    }

    private function tokenFrom(TestResponse $response): string
    {
        preg_match('#/harga-supplier/([0-9a-f-]{36})#', (string) $response->headers->get('Location'), $m);
        $this->assertNotEmpty($m, 'Tidak diarahkan ke pratinjau: '.$response->headers->get('Location').' '.json_encode(session('errors')?->all()));

        return $m[1];
    }

    /** Baris "Harga berubah" yang tampil (baris pilihan sheet lain ada di halaman tapi hidden). */
    private function visibleChange(TestResponse $response, int $partId): bool
    {
        preg_match_all('#<tr data-price-changed-row="'.$partId.'"[^>]*>#', (string) $response->getContent(), $m);

        return collect($m[0])->contains(fn (string $tag) => ! preg_match('#\shidden\b#', $tag));
    }

    public function test_numbers_and_install_prices_follow_the_owner_rules(): void
    {
        $this->assertSame(110000, SupplierPriceListReader::number('110'));
        $this->assertSame(110000, SupplierPriceListReader::number('110,000 5'));
        $this->assertSame(35000, SupplierPriceListReader::number('35000'));
        $this->assertSame(35500, SupplierPriceListReader::number('35.5'));
        $this->assertSame(1200000, SupplierPriceListReader::number('1.2'));
        $this->assertSame(2500, SupplierPriceListReader::number('2,500 2pcs'), 'harga per paket ditulis rupiah penuh');
        $this->assertSame(14000, SupplierPriceListReader::number('14,000 2pcs'));
        $this->assertNull(SupplierPriceListReader::number('TG'));
        $this->assertSame([280000, 250000], SupplierPriceListReader::installPrices('280 / 250'));
        $this->assertSame([250000, null], SupplierPriceListReader::installPrices('250 / TG'));
        $this->assertSame([250000, null], SupplierPriceListReader::installPrices('250'));
    }

    public function test_names_are_cleaned_like_the_first_catalog_import(): void
    {
        $this->assertSame(
            ['full' => 'FLEXI BOARD INF IT S23 PLUS', 'name' => 'FLEXI BOARD INF IT S23 PLUS', 'variant' => null],
            PriceListName::make('FLEXIBLE BOARD', 'FLEXI BOARD INF IT S23 PLUS 12,500', null),
        );
        $lcd = PriceListName::make('VIVO', 'LCD VIV Y20 MEETOO BLACK+TS', 'MEETOO');
        $this->assertSame('LCD VIV Y20 BLACK+TS · MEETOO', $lcd['full']);
        $battery = PriceListName::make('BATRE IPHONE', 'BATT IPHONE 12/12 PRO ORI 100% MAC+', 'MAC+');
        $this->assertSame(['BATT IPHONE 12/12 PRO', 'MAC+'], [$battery['name'], $battery['variant']]);
    }

    public function test_reader_finds_columns_by_title_and_reads_continuation_rows(): void
    {
        $file = $this->xlsx([
            'VIVO' => [
                [null, null, null, null, null],
                [null, null, 'GROSIR', 'TOKO ITC', 'USER'],
                ['LCD VIV Y20 MEETOO BLACK+TS', 'MEETOO', '108', '115', '280/250'],
                [null, 'OG', null, 125, 260],
            ],
            // Kolom bergeser: tanpa kolom harga jual, TOKO NITC di kolom C. Hanya harga toko dipakai.
            'UI CHARGE' => [
                [null, 'GROSIR', 'TOKO NITC'],
                ['FLEXI CON T/C SM A215', 20, 30],
            ],
            'BATRE 100A' => [
                ['BATT 100A', 'HARGA 1', 'HARGA 2', 'USER'],
                ['BATT INFINIX HOT 10', 80, 70, 180],
            ],
            // Kolom tanpa judul yang artinya ditetapkan Owner (14 Des 2026): Housing kolom B = modal.
            'HOUSING IPHONE' => [[null], ['LIST HOUSING IPHONE'], ['HS IPHONE 11 BLACK', 140000]],
            // Angka tanpa judul = perlu dipilih; bawaan tidak dipakai.
            'BATRE OG SUPER' => [['batt og super iphone x@153,500']],  // aturan Owner: harga di nama dikosongkan
            'IPAD' => [[null, 'LCD', 'BATRE', 'TS', 'FLEX CHARGE'], ['IPAD 9', null, 350]],      // aturan Owner: dikosongkan
            'FINGERPRINT' => [['FINGERPRINT SM A50', 80]],
            'Sheet Lain' => [['apa saja', 1]],
        ]);

        $read = (new SupplierPriceListReader)->read($file->getRealPath());
        $rows = collect(SupplierPriceListReader::priced($read, []))->keyBy(fn ($row) => $row['sheet'].':'.$row['line']);

        $this->assertSame(['Sheet Lain'], $read['skipped_sheets']);
        $this->assertSame(['VIVO:3', 'VIVO:4', 'UI CHARGE:2', 'BATRE 100A:2', 'HOUSING IPHONE:3', 'BATRE OG SUPER:1', 'IPAD:2', 'FINGERPRINT:1'], $rows->keys()->all());
        $unclear = collect($read['columns'])->whereNull('role')->pluck('label', 'id')->all();
        $this->assertSame(['FINGERPRINT|1' => 'Kolom B'], $unclear);
        $this->assertSame([['cost_price' => 140000], [], [], []], [$rows['HOUSING IPHONE:3']['prices'], $rows['BATRE OG SUPER:1']['prices'], $rows['IPAD:2']['prices'], $rows['FINGERPRINT:1']['prices']]);
        $this->assertSame(['BATT IPAD 9', 'Baterai'], [$rows['IPAD:2']['name'], $rows['IPAD:2']['category']]);
        $this->assertSame(['BATT IPHONE X', 'OG SUPER'], [$rows['BATRE OG SUPER:1']['name'], $rows['BATRE OG SUPER:1']['variant']]);

        $chosen = collect(SupplierPriceListReader::priced($read, ['HOUSING IPHONE|1' => 'shop_price', 'BATRE OG SUPER|0' => 'shop_price', 'IPAD|2' => 'shop_price', 'FINGERPRINT|1' => 'shop_price']))
            ->keyBy(fn ($row) => $row['sheet'].':'.$row['line']);
        $this->assertSame([['cost_price' => 140000], [], [], ['shop_price' => 80000]], [$chosen['HOUSING IPHONE:3']['prices'], $chosen['BATRE OG SUPER:1']['prices'], $chosen['IPAD:2']['prices'], $chosen['FINGERPRINT:1']['prices']], 'aturan Owner tidak bisa ditimpa pilihan');
        $this->assertSame(['cost_price' => 108000, 'shop_price' => 115000, 'install_price' => 280000, 'install_price_min' => 250000], $rows['VIVO:3']['prices']);
        $this->assertSame(['LCD VIV Y20 BLACK+TS', 'OG', ['shop_price' => 125000, 'install_price' => 260000]], [$rows['VIVO:4']['name'], $rows['VIVO:4']['variant'], $rows['VIVO:4']['prices']]);
        $this->assertSame(['shop_price' => 30000], $rows['UI CHARGE:2']['prices']);
        $this->assertSame(['cost_price' => 70000, 'shop_price' => 80000, 'install_price' => 180000], $rows['BATRE 100A:2']['prices']);
        $this->assertSame('Konektor Cas', $rows['UI CHARGE:2']['category']);
        $this->assertSame($this->key('VIVO', 'LCD VIV Y20 BLACK+TS · MEETOO'), $rows['VIVO:3']['key']);
    }

    public function test_owner_column_rules_for_sheets_without_clear_titles(): void
    {
        $file = $this->xlsx([
            'FLEX CHARGE IPHONE' => [
                [null, null, 'harga s', 'USER'],
                ['FLEX C/C+UI BOARD+MIC IPHONE XS MAX ORI 40', null, 70, 250],
            ],
            'BATRE MAC+' => [
                ['BATT MAC+', 'HARGA', 'HARGA 1', 'HARGA 2', 'USER'],
                ['BATT IPHONE 13 PRO ORI 100% MAC+', 164500, 185, 200, '400/350'],
                ['BATT GOOGLE PIXEL 1 ORI 100% MAC+', 65500, null, null, null],
            ],
            'FLEXIBLE ON OFF IP' => [[null, 'harga modal'], ['FLEXI O/F+VOL IP 12/12 PRO', '14,000 2pcs'], ['FLEXI O/F IP 6 PLUS+MIC+BLITE', '2,500 2pcs']],
            'FLEXIBLE Z FOLDFLIP' => [
                [null, null, 'HARGA 1', 'HARGA 2', '+ PASANG'],
                ['LF003245', 'FLEXIBLE LCD SAMSUNG Z FLIP 4 5G/F721 ORI NEW', '180 (ORI SURYA)', '220 (ORI LF)', '1,300/1,200'],
            ],
            'LEM LCD' => [[null], [null], ['LEM OG 888 50ML HITAM / PUTIH', 20]],
            'BATRE OG SUPER' => [[null], [null], ['batt og super iphone xs max@173,000']],
        ]);

        $read = (new SupplierPriceListReader)->read($file->getRealPath());
        $prices = collect(SupplierPriceListReader::priced($read, []))->mapWithKeys(fn ($row) => [$row['sheet'].':'.$row['line'] => $row['prices']])->all();

        $this->assertSame([], collect($read['columns'])->whereNull('role')->pluck('id')->all(), 'tidak ada kolom yang perlu dipilih');
        $this->assertSame([
            'FLEX CHARGE IPHONE:2' => ['shop_price' => 70000, 'install_price' => 250000],
            'BATRE MAC+:2' => ['cost_price' => 164500, 'shop_price' => 185000, 'install_price' => 400000, 'install_price_min' => 350000],
            'BATRE MAC+:3' => ['cost_price' => 65500],
            'FLEXIBLE ON OFF IP:2' => ['cost_price' => 14000],
            'FLEXIBLE ON OFF IP:3' => ['cost_price' => 2500],
            'FLEXIBLE Z FOLDFLIP:2' => ['shop_price' => 220000, 'install_price' => 1300000, 'install_price_min' => 1200000],
            'LEM LCD:3' => [],  // tetap masuk katalog, harga diisi Owner
            'BATRE OG SUPER:3' => [],
        ], $prices);
    }

    public function test_preview_then_save_updates_linked_prices_adds_new_parts_and_links_same_names(): void
    {
        $y20 = $this->part('LCD/Layar', 'LCD VIV Y20 BLACK+TS', 'MEETOO',
            ['cost_price' => 100000, 'shop_price' => 115000, 'install_price' => 250000, 'install_price_min' => 230000],
            $this->key('VIVO', 'LCD VIV Y20 BLACK+TS · MEETOO'));
        $y21 = $this->part('LCD/Layar', 'LCD VIV Y21 BLACK+TS', 'MEETOO', ['install_price' => 300000, 'install_price_min' => 280000],
            $this->key('VIVO', 'LCD VIV Y21 BLACK+TS · MEETOO'));
        $same = $this->part('LCD/Layar', 'LCD VIV Y30 BLACK+TS', 'OG', ['shop_price' => 150000], $this->key('VIVO', 'LCD VIV Y30 BLACK+TS · OG'));
        $unlinked = $this->part('LCD/Layar', 'LCD VIV Y50 BLACK+TS', 'OG');
        $gone = $this->part('LCD/Layar', 'LCD VIV Y91 BLACK+TS', 'OG', [], $this->key('VIVO', 'LCD VIV Y91 BLACK+TS · OG'));

        $file = $this->xlsx(['VIVO' => [
            [null, null, 'GROSIR', 'TOKO ITC', 'USER'],
            ['LCD VIV Y20 MEETOO BLACK+TS', 'MEETOO', 108, 120, '280/260'],   // naik
            ['LCD VIV Y21 MEETOO BLACK+TS', 'MEETOO', null, null, 270],        // turun, terendah lama 280 > 270 → dikosongkan
            ['LCD VIV Y30 BLACK+TS', 'OG', null, 150, null],                   // sama
            ['LCD VIV Y50 BLACK+TS', 'OG', 90, 95, 200],                       // nama sama barang belum terhubung → hubungkan
            ['LCD VIV Y99 BLACK+TS', 'OG', 200, 210, 400],                     // baru
            ['LCD VIV Y100 BLACK+TS', 'OG', 300, 310, 500],                    // baru, dilewati
        ]]);

        $token = $this->tokenFrom($this->upload($file));
        $preview = $this->get(route('admin.sparepart.harga-supplier.preview', ['token' => $token]))->assertOk()
            ->assertSee('data-price-up>1<', false)->assertSee('data-price-down>1<', false)
            ->assertSee('data-price-same>1<', false)->assertSee('data-price-new>3<', false)
            ->assertSee('data-price-missing>1<', false)
            ->assertSee('Nama sama: LCD VIV Y50 BLACK+TS · OG')->assertSee('LCD VIV Y91 BLACK+TS · OG');
        $this->assertSame(1, substr_count((string) $preview->getContent(), 'data-price-changed-row="'.$y20->id.'"'));

        $this->post(route('admin.sparepart.harga-supplier.store', ['token' => $token]), ['decision' => [
            $this->key('VIVO', 'LCD VIV Y100 BLACK+TS · OG') => 'skip',
        ], 'price' => [
            // Diubah di pratinjau: modal dibetulkan, harga pasang dikosongkan (= tidak diisi).
            $this->key('VIVO', 'LCD VIV Y99 BLACK+TS · OG') => ['cost_price' => '205000', 'shop_price' => '210000', 'install_price' => ''],
        ]])->assertRedirect(route('admin.sparepart'))->assertSessionHas('status', 'Harga supplier disimpan: 2 harga berubah, 1 dihubungkan ke barang lama, 1 barang baru, 1 dilewati.');

        $this->assertSame([108000, 120000, 280000, 260000], array_values($y20->refresh()->only(SparePart::PRICE_FIELDS)));
        $this->assertSame([270000, null], [$y21->refresh()->install_price, $y21->install_price_min]);
        $this->assertSame(1, SparePartPriceChange::query()->where('spare_part_id', $y20->id)->where('source', 'import')->where('changed_by', $this->admin->id)->count());
        $this->assertSame(0, SparePartPriceChange::query()->where('spare_part_id', $same->id)->count());
        $this->assertSame([$this->key('VIVO', 'LCD VIV Y50 BLACK+TS · OG'), 95000], [$unlinked->refresh()->price_list_key, $unlinked->shop_price]);
        $this->assertNull($gone->refresh()->cost_price);

        $new = SparePart::query()->where('name', 'LCD VIV Y99 BLACK+TS · OG')->sole();
        $this->assertSame(['OG', 'LCD/Layar', 205000, 210000, null, true], [$new->variant, $new->category->name, $new->cost_price, $new->shop_price, $new->install_price, $new->is_active]);
        $this->assertSame(0, SparePart::query()->where('name', 'like', 'LCD VIV Y100%')->count());

        // Token sekali pakai.
        $this->get(route('admin.sparepart.harga-supplier.preview', ['token' => $token]))->assertRedirect(route('admin.sparepart.harga-supplier'));
    }

    public function test_same_as_suggestion_needs_same_quality_and_only_added_phone_models(): void
    {
        $old = $this->part('LCD/Layar', 'LCD SM A307 OLED BLACK+TS (GALAXY A30S)', 'MEETOO', ['install_price' => 350000],
            $this->key('SAMSUNG', 'LCD SM A307 OLED BLACK+TS (GALAXY A30S) · MEETOO'));
        $sibling = $this->part('LCD/Layar', 'LCD SM A307 OLED BLACK+TS (GALAXY A30S)', 'OG', ['install_price' => 300000],
            $this->key('SAMSUNG', 'LCD SM A307 OLED BLACK+TS (GALAXY A30S) · OG'));

        $a10 = $this->part('LCD/Layar', 'LCD SM A105 BLACK+TS/A105F (GALAXY A10)', 'OG', ['install_price' => 200000],
            $this->key('SAMSUNG', 'LCD SM A105 BLACK+TS/A105F (GALAXY A10) · OG'));
        $a20 = $this->part('LCD/Layar', 'LCD SM A205 BLACK+TS (GALAXY A20)', 'OG', ['install_price' => 250000],
            $this->key('SAMSUNG', 'LCD SM A205 BLACK+TS (GALAXY A20) · OG'));

        $file = $this->xlsx(['SAMSUNG' => [
            [null, null, 'GROSIR', 'TOKO ITC', 'USER'],
            ['LCD SM A307 OLED BLACK+TS (GALAXY A30S)', 'OG', null, null, 300],
            ['LCD SM A307 OLED BLACK+TS (GALAXY A30S)', 'MEETOO OLED', null, null, 375],  // kualitas lain = barang lain
            ['LCD SM A105 BLACK+TS/A105F/M105 (GALAXY A10)', 'OG', null, null, 210],     // tipe HP ditambah
            ['LCD SM A207 BLACK+TS (GALAXY A20S)', 'OG', null, null, 260],               // barang lain (kode beda)
        ]]);
        $token = $this->tokenFrom($this->upload($file));
        $this->get(route('admin.sparepart.harga-supplier.preview', ['token' => $token]))->assertOk()
            ->assertSee('Tipe HP ditambah/dikurangi: LCD SM A105 BLACK+TS/A105F (GALAXY A10) · OG</span>', false)
            ->assertSee('data-price-missing>2<', false);  // A307 MEETOO & A205 hilang; MEETOO OLED dan A207 barang lain

        $this->post(route('admin.sparepart.harga-supplier.store', ['token' => $token]))->assertRedirect();

        $this->assertSame([350000, $this->key('SAMSUNG', 'LCD SM A307 OLED BLACK+TS (GALAXY A30S) · MEETOO')], [$old->refresh()->install_price, $old->price_list_key]);
        $this->assertSame(375000, SparePart::query()->where('name', 'LCD SM A307 OLED BLACK+TS (GALAXY A30S) · MEETOO OLED')->sole()->install_price);
        $this->assertSame(300000, $sibling->refresh()->install_price, 'barang saudara yang masih ada di Excel tidak disentuh');
        $this->assertSame([210000, 250000], [$a10->refresh()->install_price, $a20->refresh()->install_price]);
        $this->assertSame(260000, SparePart::query()->where('name', 'LCD SM A207 BLACK+TS (GALAXY A20S) · OG')->sole()->install_price);
        $this->assertSame(6, SparePart::query()->count());
    }

    public function test_unclear_columns_are_chosen_in_the_preview_and_differing_duplicates_are_warned(): void
    {
        SparePartCategory::query()->firstOrCreate(['name' => 'Fingerprint']);
        $fingerKey = $this->key('FINGERPRINT', 'FINGERPRINT SM A50');
        $fingerPart = $this->part('Fingerprint', 'FINGERPRINT SM A50', null, ['cost_price' => 130000], $fingerKey);
        $redmi = $this->part('LCD/Layar', 'LCD XM RDM 9 BLACK+TS', 'MEETOO', ['install_price' => 250000], $this->key('XIAOMI', 'LCD XM RDM 9 BLACK+TS · MEETOO'));

        $file = $this->xlsx([
            'FINGERPRINT' => [['FINGERPRINT SM A50', 140]],
            ' XIAOMI' => [
                [null, null, 'GROSIR', 'TOKO ITC', 'USER'],
                ['LCD XM RDM 9 MEETOO BLACK+TS', 'MEETOO', 110, 115, 260],
                ['LCD XM RDM 9 MEETOO BLACK+TS', 'MEETOO', 110, 115, '250/230'],   // dobel, harga beda
            ],
        ]);
        $token = $this->tokenFrom($this->upload($file));
        $preview = route('admin.sparepart.harga-supplier.preview', ['token' => $token]);

        $this->get($preview)->assertOk()
            ->assertSee('data-price-unclear="1"', false)->assertSee('data-price-dupes="1"', false)
            ->assertSee('USER 250/230')->assertDontSee('data-price-changed-row="'.$fingerPart->id.'"', false);

        $this->get($preview)->assertSee('data-price-unclear-item="'.$fingerKey.'"', false)->assertSee('Kolom B: <b>140</b>', false)
            ->assertSee('katalog sekarang: Modal')->assertSee('130.000')->assertSee('Toko (ITC)');

        $this->post(route('admin.sparepart.harga-supplier.choose', ['token' => $token]), ['choice' => ['FINGERPRINT|1' => 'cost_price', 'VIVO|9' => 'cost_price']])
            ->assertRedirect($preview);
        $this->get($preview)->assertOk()->assertSee('data-price-changed-row="'.$fingerPart->id.'"', false)
            ->assertSee('name="price['.$fingerKey.'][cost_price]" value="140000"', false);

        // Koreksi per barang: harga pasang diisi tangan; tetap ada setelah Terapkan berikutnya (browser hanya kirim kotak yang diubah).
        $this->post(route('admin.sparepart.harga-supplier.choose', ['token' => $token]), ['price' => [$fingerKey => ['install_price' => '325000']]])
            ->assertRedirect($preview);
        // Pindah sheet lewat tombol: isian ikut disimpan, lalu sheet itu yang dibuka.
        $this->post(route('admin.sparepart.harga-supplier.choose', ['token' => $token]), ['price' => [$fingerKey => ['cost_price' => '145000']], 'goto_sheet' => 'FINGERPRINT'])
            ->assertRedirect(route('admin.sparepart.harga-supplier.preview', ['token' => $token, 'sheet' => 'FINGERPRINT']));
        $this->get($preview)->assertSee('name="price['.$fingerKey.'][install_price]" value="325000"', false)
            ->assertSee('name="price['.$fingerKey.'][cost_price]" value="145000"', false);

        $this->post(route('admin.sparepart.harga-supplier.choose', ['token' => $token]), ['choice' => ['FINGERPRINT|1' => 'harga_lain']])
            ->assertSessionHasErrors('choice.FINGERPRINT|1');
        $this->post(route('admin.sparepart.harga-supplier.store', ['token' => $token]), ['price' => [$fingerKey => ['cost_price' => '140.000']]])
            ->assertSessionHasErrors();
        $this->assertSame(130000, $fingerPart->refresh()->cost_price, 'harga tidak valid = tidak ada yang disimpan');

        $this->post(route('admin.sparepart.harga-supplier.store', ['token' => $token]))->assertRedirect();
        $this->assertSame([145000, 325000], [$fingerPart->refresh()->cost_price, $fingerPart->install_price]);
        $this->assertSame([110000, 115000, 260000, null], array_values($redmi->refresh()->only(SparePart::PRICE_FIELDS)), 'baris dobel: yang atas dipakai');
    }

    public function test_same_item_in_two_sheets_uses_the_sheet_that_changed_or_the_users_pick(): void
    {
        $macKey = fn (string $name) => $this->key('BATRE MAC+', $name.' · MAC+');
        // Katalog = harga BATRE MAC+ upload lalu.
        $six = $this->part('Baterai', 'BATT IPHONE 6S', 'MAC+', ['cost_price' => 74500, 'shop_price' => 90000, 'install_price' => 150000], $macKey('BATT IPHONE 6S'));
        $eight = $this->part('Baterai', 'BATT IPHONE 8', 'MAC+', ['cost_price' => 82500, 'shop_price' => 100000, 'install_price' => 180000], $macKey('BATT IPHONE 8'));
        $eleven = $this->part('Baterai', 'BATT IPHONE 11', 'MAC+', ['cost_price' => 110000, 'shop_price' => 125000, 'install_price' => 250000], $macKey('BATT IPHONE 11'));

        $file = $this->xlsx([
            'BATRE MAC+' => [
                ['BATT MAC+', 'HARGA', 'HARGA 1', 'HARGA 2', 'USER'],
                ['BATT IPHONE 6S ORI 100% MAC+', 74500, 90, null, 150],    // sama dengan katalog
                ['BATT IPHONE 8 ORI 100% MAC+', 80000, 95, null, 170],     // turun
                ['BATT IPHONE 11 ORI 100% MAC+', 115000, 130, null, 260],  // naik
            ],
            'BATRE IPHONE' => [
                [null, null, 'GROSIR', 'TOKO ITC', 'USER'],
                ['BATT IPHONE 6S ORI 100% MAC+', 'MAC+', 70, 85, 140],     // berubah (turun) → dipakai otomatis
                ['BATT IPHONE 8 ORI 100% MAC+', 'MAC+', 82.5, 100, 180],   // sama dengan katalog → BATRE MAC+ dipakai
                ['BATT IPHONE 11 ORI 100% MAC+', 'MAC+', 120, 135, 280],   // dua-duanya berubah, beda → harus dipilih
            ],
        ]);
        $token = $this->tokenFrom($this->upload($file));
        $preview = route('admin.sparepart.harga-supplier.preview', ['token' => $token]);
        $elevenId = sha1('batt iphone 11 · mac+');

        $this->get($preview)->assertOk()
            ->assertSee('data-price-doubles="3"', false)->assertSee('data-price-doubles-pick="1"', false)
            ->assertSee('data-price-new>0<', false)->assertDontSee('data-price-twins=', false)
            ->assertSee('name="twin['.$elevenId.']" value="'.$macKey('BATT IPHONE 11').'" data-sheet="BATRE MAC+"  required', false);

        // Belum dipilih: harga BATT IPHONE 11 tidak diubah, yang lain tetap disimpan.
        $this->post(route('admin.sparepart.harga-supplier.choose', ['token' => $token]))->assertRedirect();
        $page = $this->get($preview)->assertSee('data-price-changed-count>2<', false);
        $this->assertFalse($this->visibleChange($page, $eleven->id));
        $this->assertTrue($this->visibleChange($page, $six->id));
        $this->assertTrue($this->visibleChange($page, $eight->id));
        // Baris kedua pilihan BATT IPHONE 11 sudah disiapkan (hidden) untuk ditukar di layar tanpa reload.
        $page->assertSee('data-double-alt="'.$elevenId.'" data-option="'.$macKey('BATT IPHONE 11').'"', false)
            ->assertSee('data-double-alt="'.$elevenId.'" data-option="'.$this->key('BATRE IPHONE', 'BATT IPHONE 11 · MAC+').'"', false);

        // Ganti pilihan di pratinjau (radio → hitung ulang): daftar Harga berubah ikut pilihan.
        $this->post(route('admin.sparepart.harga-supplier.choose', ['token' => $token]), ['twin' => [$elevenId => $this->key('BATRE IPHONE', 'BATT IPHONE 11 · MAC+')]])->assertRedirect();
        $page = $this->get($preview)->assertSee('data-price-doubles-pick="1"', false)->assertSee('data-price-changed-count>3<', false)
            ->assertSee('value="'.$this->key('BATRE IPHONE', 'BATT IPHONE 11 · MAC+').'" data-sheet="BATRE IPHONE" checked', false);
        $this->assertTrue($this->visibleChange($page, $eleven->id));

        $this->post(route('admin.sparepart.harga-supplier.store', ['token' => $token]), ['twin' => [$elevenId => $this->key('BATRE IPHONE', 'BATT IPHONE 11 · MAC+')]])
            ->assertRedirect()->assertSessionHas('status', 'Harga supplier disimpan: 3 harga berubah, 0 dihubungkan ke barang lama, 0 barang baru.');

        $prices = fn (SparePart $part) => array_slice(array_values($part->refresh()->only(SparePart::PRICE_FIELDS)), 0, 3);
        $this->assertSame([70000, 85000, 140000], $prices($six), 'sheet yang berubah dipakai, harga turun ikut masuk');
        $this->assertSame([80000, 95000, 170000], $prices($eight));
        $this->assertSame([120000, 135000, 280000], $prices($eleven), 'pilihan pengguna');
        $this->assertSame(3, SparePart::query()->count());
    }

    public function test_reupload_keeps_the_pick_and_compares_with_the_previous_file(): void
    {
        $iphoneKey = fn (string $name) => $this->key('BATRE IPHONE', $name.' · MAC+');
        $macKey = fn (string $name) => $this->key('BATRE MAC+', $name.' · MAC+');
        $pro = $this->part('Baterai', 'BATT IPHONE 11 PRO', 'MAC+', ['cost_price' => 150000, 'shop_price' => 160000, 'install_price' => 300000], $macKey('BATT IPHONE 11 PRO'));
        $max = $this->part('Baterai', 'BATT IPHONE 11 PRO MAX', 'MAC+', ['cost_price' => 170000, 'shop_price' => 180000, 'install_price' => 320000], $macKey('BATT IPHONE 11 PRO MAX'));
        $file = fn (array $mac, array $iphone) => $this->xlsx([
            'BATRE MAC+' => [
                ['BATT MAC+', 'HARGA', 'HARGA 1', 'HARGA 2', 'USER'],
                ['BATT IPHONE 11 PRO ORI 100% MAC+', ...$mac[0]],
                ['BATT IPHONE 11 PRO MAX ORI 100% MAC+', ...$mac[1]],
            ],
            'BATRE IPHONE' => [
                [null, null, 'GROSIR', 'TOKO ITC', 'USER'],
                ['BATT IPHONE 11 PRO ORI 100% MAC+', 'MAC+', ...$iphone[0]],
                ['BATT IPHONE 11 PRO MAX ORI 100% MAC+', 'MAC+', ...$iphone[1]],
            ],
        ]);
        $mac12 = [[157000, 175, null, 300], [179500, 200, null, 350]];
        $iphone12 = [[175, 185, 350], [200, 200, 400]];
        $save = function (UploadedFile $upload, array $picks = []) {
            $token = $this->tokenFrom($this->upload($upload));
            $this->post(route('admin.sparepart.harga-supplier.store', ['token' => $token]), ['twin' => $picks])->assertRedirect();

            return $token;
        };
        $prices = fn (SparePart $part) => array_slice(array_values($part->refresh()->only(SparePart::PRICE_FIELDS)), 0, 3);
        $ids = [sha1('batt iphone 11 pro · mac+') => $iphoneKey('BATT IPHONE 11 PRO'), sha1('batt iphone 11 pro max · mac+') => $iphoneKey('BATT IPHONE 11 PRO MAX')];

        // File 12 Des: dua sheet beda dengan katalog → pengguna memilih BATRE IPHONE.
        $save($file($mac12, $iphone12), $ids);
        $this->assertSame([175000, 185000, 350000], $prices($pro));
        $this->assertSame([200000, 200000, 400000], $prices($max));
        $this->assertSame($iphoneKey('BATT IPHONE 11 PRO'), $pro->price_list_doubles['pick']);

        // File yang sama di-upload lagi (mis. dari akun Owner): tidak ada yang berubah, pilihan tetap.
        $token = $this->tokenFrom($this->upload($file($mac12, $iphone12)));
        $this->get(route('admin.sparepart.harga-supplier.preview', ['token' => $token]))->assertOk()
            ->assertSee('data-price-doubles-pick="0"', false)
            ->assertSee('value="'.$iphoneKey('BATT IPHONE 11 PRO').'" data-sheet="BATRE IPHONE" checked', false)
            ->assertSee('data-price-changed-count>0<', false);
        $this->post(route('admin.sparepart.harga-supplier.store', ['token' => $token]))->assertRedirect()
            ->assertSessionHas('status', 'Harga supplier disimpan: 0 harga berubah, 0 dihubungkan ke barang lama, 0 barang baru.');
        $this->assertSame([175000, 185000, 350000], $prices($pro));

        // File berikutnya: papa hanya mengubah BATRE MAC+ untuk 11 PRO → sheet itu yang dipakai;
        // 11 PRO MAX tidak berubah di sheet mana pun → tetap BATRE IPHONE.
        $save($file([[160000, 180, null, 330], $mac12[1]], $iphone12));
        $this->assertSame([160000, 180000, 330000], $prices($pro), 'sheet yang berubah dari file lalu dipakai');
        $this->assertSame([200000, 200000, 400000], $prices($max), 'tidak ada yang berubah: sheet terakhir dipakai');
        $this->assertSame($macKey('BATT IPHONE 11 PRO'), $pro->price_list_doubles['pick']);
    }

    public function test_shop_price_is_only_shown_to_the_branch_that_sells_parts(): void
    {
        $serpong = Branch::factory()->create(['code' => 'NS02', 'name' => 'Serpong']);
        $this->actingAs(User::factory()->admin()->forBranch($serpong)->create());
        $file = $this->xlsx(['FINGERPRINT' => [['FINGERPRINT SM A50', 80]]]);
        $token = $this->tokenFrom($this->upload($file));

        $this->get(route('admin.sparepart.harga-supplier.preview', ['token' => $token]))->assertOk()
            ->assertSee('data-price-unclear-item', false)->assertDontSee('Toko (ITC)')->assertDontSee('[shop_price]', false);
    }

    public function test_owner_can_update_prices_from_a_store_menu_and_tokens_are_per_user(): void
    {
        $owner = User::factory()->owner()->create();
        $this->actingAs($owner);
        $file = $this->xlsx(['OPPO' => [[null, 'KWALITAS', 'GROSIR', 'TOKO ITC', 'USER'], ['LCD OPP A15 BLACK+TS', 'OG', 95, 100, 200]]]);

        $response = $this->upload($file, 'owner.toko.', ['branch' => 'NS01']);
        $token = $this->tokenFrom($response);
        $this->assertStringContainsString('/owner/toko/NS01/sparepart/harga-supplier/', (string) $response->headers->get('Location'));

        $this->actingAs($this->admin);
        $this->get(route('admin.sparepart.harga-supplier.preview', ['token' => $token]))->assertRedirect(route('admin.sparepart.harga-supplier'));

        $this->actingAs($owner);
        $this->post(route('owner.toko.sparepart.harga-supplier.store', ['branch' => 'NS01', 'token' => $token]))->assertRedirect();
        $this->assertSame(100000, SparePart::query()->where('name', 'LCD OPP A15 BLACK+TS · OG')->sole()->shop_price);
    }

    public function test_bad_files_are_refused_and_technicians_have_no_access(): void
    {
        $this->upload(UploadedFile::fake()->createWithContent('harga.csv', "a,b\n1,2\n"))->assertSessionHasErrors('file');
        $this->upload($this->xlsx(['Sheet1' => [['Nama', 'Harga'], ['Apa saja', 1000]]]))
            ->assertSessionHasErrors(['file' => 'Tidak ada barang yang terbaca. Pastikan ini file daftar harga supplier (sheet VIVO, SAMSUNG, OPPO, ...).']);
        $this->post(route('admin.sparepart.harga-supplier.store', ['token' => (string) Str::uuid()]))->assertRedirect(route('admin.sparepart.harga-supplier'));
        $this->get(route('admin.sparepart.harga-supplier'))->assertOk()->assertSee('Unggah Excel supplier');

        $this->actingAs(User::factory()->teknisi()->create());
        $this->get(route('admin.sparepart.harga-supplier'))->assertForbidden();
        $this->post(route('admin.sparepart.harga-supplier.upload'), [])->assertForbidden();
    }
}
