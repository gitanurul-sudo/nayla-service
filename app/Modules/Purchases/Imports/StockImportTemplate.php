<?php

namespace App\Modules\Purchases\Imports;

use App\Modules\Inventory\Queries\CatalogOptions;
use Illuminate\Support\Str;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Common\Entity\Style\Style;
use OpenSpout\Writer\XLSX\Entity\SheetView;
use OpenSpout\Writer\XLSX\Writer;

/** Template .xlsx import stok (Slice 13B): sheet "Data" + sheet "Petunjuk" berisi daftar kategori. */
final class StockImportTemplate
{
    public const HEADERS = ['Nama barang', 'Kategori', 'Merek/Kualitas', 'Tipe HP cocok', 'SKU', 'Stok min', 'Harga modal', 'Jumlah', 'Harga pasang', 'Harga pasang terendah', 'Harga toko'];

    public function __construct(private readonly CatalogOptions $catalog) {}

    /** Tulis template ke file sementara dan kembalikan path-nya. */
    public function write(): string
    {
        $path = sys_get_temp_dir().DIRECTORY_SEPARATOR.'template-import-'.Str::uuid().'.xlsx';
        $bold = new Style(fontBold: true, backgroundColor: 'F1C47B');
        $muted = new Style(fontItalic: true, fontColor: '808080');

        $writer = new Writer;
        $writer->openToFile($path);

        $sheet = $writer->getCurrentSheet();
        $sheet->setName('Data');
        $sheet->setSheetView((new SheetView)->withFreezeRow(2));
        $sheet->setColumnWidth(30, 1);
        $sheet->setColumnWidth(16, 2, 5, 6, 7, 8, 9, 10, 11);
        $sheet->setColumnWidth(20, 3);
        $sheet->setColumnWidth(32, 4);
        $writer->addRow(Row::fromValuesWithStyle(self::HEADERS, $bold));

        $writer->addNewSheetAndMakeItCurrent()->setName('Petunjuk');
        $guide = $writer->getCurrentSheet();
        $guide->setColumnWidth(30, 1);
        $guide->setColumnWidth(16, 2, 3, 5, 6, 7, 8);
        $guide->setColumnWidth(26, 4);
        foreach ([
            ['Cara isi: tulis data di sheet "Data", satu baris = satu sparepart.'],
            ['• Nama barang & Kategori wajib. Kategori harus salah satu dari daftar di bawah.'],
            ['• Merek/Kualitas: beda merek = sparepart sendiri, mis. "GX Incell", "Original". Boleh kosong.'],
            ['• Tipe HP cocok: pisahkan dengan koma, tulis merek + tipe, mis. "iPhone 11, iPhone 11 Pro". Tipe baru dibuat otomatis.'],
            ['• Stok min kosong = 2. Harga modal per pcs dalam rupiah, tanpa titik juga boleh.'],
            ['• Jumlah: mode Stok awal = stok sekarang di toko (dilewati bila sparepart sudah punya stok); mode Barang datang = jumlah yang datang.'],
            ['• Harga pasang = harga ke pelanggan (sudah termasuk pasang); Harga pasang terendah = batas nego; Harga toko = jual lepas (toko ITC). Semua opsional.'],
            ['• Sparepart yang namanya sudah ada di katalog tidak diubah; hanya stok, tipe HP, dan HARGA yang diisi yang diperbarui.'],
            [''],
            ['Daftar kategori'],
        ] as $line) {
            $writer->addRow(Row::fromValues($line));
        }
        foreach ($this->catalog->categories() as $category) {
            $writer->addRow(Row::fromValues([$category->name]));
        }

        $writer->addRow(Row::fromValues(['']));
        $writer->addRow(Row::fromValuesWithStyle(['Contoh isi'], $bold));
        $writer->addRow(Row::fromValuesWithStyle(self::HEADERS, $bold));
        $writer->addRow(Row::fromValuesWithStyle(['LCD iPhone 11', 'LCD/Layar', 'GX Incell', 'iPhone 11', '', 2, 350000, 3, 550000, 500000, 400000], $muted));
        $writer->addRow(Row::fromValuesWithStyle(['Baterai iPhone 11', 'Baterai', 'Vizz', 'iPhone 11', '', 2, 120000, 5, 250000, '', 150000], $muted));
        $writer->addRow(Row::fromValuesWithStyle(['Antigores 9D', 'Aksesoris', '', 'Samsung A15, Samsung A25', '', 5, 8000, 20, 25000, 20000, ''], $muted));

        $writer->close();

        return $path;
    }
}
