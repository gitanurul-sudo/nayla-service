<?php

/*
| Route sparepart & stok bersama (Slice 13A). Dimuat di dalam grup Admin (routes/web/admin.php,
| cabang = akun staf) dan grup Owner per toko (routes/web/owner.php, /owner/toko/{branch}, cabang =
| OwnerActsForBranch). Controller dan view sama; link memakai App\Support\Http\Workspace.
*/

use App\Modules\Inventory\Controllers\CatalogMasterController;
use App\Modules\Inventory\Controllers\SparePartController;
use App\Modules\Inventory\Controllers\StockMovementController;
use App\Modules\Inventory\Controllers\StockTransferController;
use App\Modules\Inventory\Controllers\SupplierPriceListController;
use App\Modules\Purchases\Controllers\PurchaseController;
use App\Modules\Purchases\Controllers\StockImportController;
use App\Modules\Purchases\Controllers\SupplierController;
use App\Modules\Purchases\Controllers\SupplierReturnController;
use Illuminate\Support\Facades\Route;

// Inventori Dasar — katalog global, stok per cabang (OD-06/07/15), stok cabang lain baca-saja.
// Sengaja tanpa hapus: sparepart/kategori/model dinonaktifkan; ledger append-only.
Route::get('/sparepart', [SparePartController::class, 'index'])
    ->name('sparepart');
Route::get('/sparepart/tambah', [SparePartController::class, 'create'])
    ->name('sparepart.create');
Route::post('/sparepart', [SparePartController::class, 'store'])
    ->name('sparepart.store');
// Slice 13B — import stok dari file (.xlsx/.csv): unggah → pratinjau → simpan.
Route::get('/sparepart/import', [StockImportController::class, 'create'])
    ->name('sparepart.import');
Route::get('/sparepart/import/template', [StockImportController::class, 'template'])
    ->name('sparepart.import.template');
Route::post('/sparepart/import', [StockImportController::class, 'upload'])
    ->middleware('throttle:stock-import')->name('sparepart.import.upload');
Route::get('/sparepart/import/{token}', [StockImportController::class, 'preview'])
    ->whereUuid('token')->name('sparepart.import.preview');
Route::post('/sparepart/import/{token}', [StockImportController::class, 'store'])
    ->whereUuid('token')->name('sparepart.import.store');
// CR-UJI-31 — update harga dari Excel daftar harga supplier: unggah → pratinjau → simpan.
Route::get('/sparepart/harga-supplier', [SupplierPriceListController::class, 'create'])
    ->name('sparepart.harga-supplier');
Route::post('/sparepart/harga-supplier', [SupplierPriceListController::class, 'upload'])
    ->middleware('throttle:stock-import')->name('sparepart.harga-supplier.upload');
Route::get('/sparepart/harga-supplier/{token}', [SupplierPriceListController::class, 'preview'])
    ->whereUuid('token')->name('sparepart.harga-supplier.preview');
Route::post('/sparepart/harga-supplier/{token}', [SupplierPriceListController::class, 'store'])
    ->whereUuid('token')->name('sparepart.harga-supplier.store');
Route::post('/sparepart/harga-supplier/{token}/arti-angka', [SupplierPriceListController::class, 'choose'])
    ->whereUuid('token')->name('sparepart.harga-supplier.choose');
Route::get('/sparepart/{sparePart}', [SparePartController::class, 'show'])
    ->whereNumber('sparePart')->name('sparepart.show');
Route::get('/sparepart/{sparePart}/edit', [SparePartController::class, 'edit'])
    ->whereNumber('sparePart')->name('sparepart.edit');
Route::put('/sparepart/{sparePart}', [SparePartController::class, 'update'])
    ->whereNumber('sparePart')->name('sparepart.update');
// CR-UJI-9 — ubah harga cepat dari baris katalog.
Route::patch('/sparepart/{sparePart}/harga', [SparePartController::class, 'updatePrices'])
    ->whereNumber('sparePart')->name('sparepart.harga');
// Stok minimum langsung dari halaman detail (berlaku semua cabang).
Route::patch('/sparepart/{sparePart}/stok-minimum', [SparePartController::class, 'updateMinStock'])
    ->whereNumber('sparePart')->name('sparepart.stok-minimum');
// CR-UJI-12 — kualitas baru dari barang yang sudah ada (dari form Stok Masuk).
Route::post('/sparepart/{sparePart}/kualitas', [SparePartController::class, 'storeVariant'])
    ->whereNumber('sparePart')->name('sparepart.kualitas');
Route::post('/sparepart/{sparePart}/stok', [StockMovementController::class, 'store'])
    ->whereNumber('sparePart')->name('sparepart.stok');
Route::get('/master-sparepart', [CatalogMasterController::class, 'index'])
    ->name('master-sparepart');
Route::post('/master-sparepart/kategori', [CatalogMasterController::class, 'storeCategory'])
    ->name('master-sparepart.kategori.store');
Route::patch('/master-sparepart/kategori/{category}', [CatalogMasterController::class, 'toggleCategory'])
    ->whereNumber('category')->name('master-sparepart.kategori.toggle');
// Stok minimum massal per kategori (default hanya sparepart yang masih 0).
Route::patch('/master-sparepart/kategori/{category}/stok-minimum', [CatalogMasterController::class, 'categoryMinStock'])
    ->whereNumber('category')->name('master-sparepart.kategori.stok-minimum');
// Slice 7B (OD-18): masa garansi default per kategori sparepart.
Route::patch('/master-sparepart/kategori/{category}/garansi', [CatalogMasterController::class, 'categoryWarranty'])
    ->whereNumber('category')->name('master-sparepart.kategori.garansi');
Route::post('/master-sparepart/model', [CatalogMasterController::class, 'storeDeviceModel'])
    ->name('master-sparepart.model.store');
Route::patch('/master-sparepart/model/{deviceModel}', [CatalogMasterController::class, 'toggleDeviceModel'])
    ->whereNumber('deviceModel')->name('master-sparepart.model.toggle');

// Slice 5A — supplier global (OD-16) & pembelian per cabang (§14.4.3). Tanpa hapus:
// supplier dinonaktifkan; pembelian append-only (koreksi = penyesuaian stok beralasan).
Route::get('/supplier', [SupplierController::class, 'index'])
    ->name('supplier');
Route::post('/supplier', [SupplierController::class, 'store'])
    ->name('supplier.store');
Route::get('/supplier/{supplier}/edit', [SupplierController::class, 'edit'])
    ->whereNumber('supplier')->name('supplier.edit');
Route::put('/supplier/{supplier}', [SupplierController::class, 'update'])
    ->whereNumber('supplier')->name('supplier.update');
Route::patch('/supplier/{supplier}/status', [SupplierController::class, 'toggle'])
    ->whereNumber('supplier')->name('supplier.toggle');
Route::get('/pembelian', [PurchaseController::class, 'index'])
    ->name('pembelian');
Route::get('/pembelian/tambah', [PurchaseController::class, 'create'])
    ->name('pembelian.create');
Route::post('/pembelian', [PurchaseController::class, 'store'])
    ->name('pembelian.store');
Route::get('/pembelian/{purchase}', [PurchaseController::class, 'show'])
    ->whereNumber('purchase')->name('pembelian.show');

// Slice 7A — retur ke supplier (§16.9): append-only, hasil boleh dipecah per jumlah.
Route::get('/retur-supplier', [SupplierReturnController::class, 'index'])
    ->name('retur-supplier');
Route::post('/retur-supplier', [SupplierReturnController::class, 'store'])
    ->name('retur-supplier.store');
Route::get('/retur-supplier/{supplierReturn}', [SupplierReturnController::class, 'show'])
    ->whereNumber('supplierReturn')->name('retur-supplier.show');
Route::post('/retur-supplier/{supplierReturn}/hasil', [SupplierReturnController::class, 'resolve'])
    ->whereNumber('supplierReturn')->name('retur-supplier.hasil');

// Slice 9A — transfer stok antar cabang. {transfer} = id; dicari lewat scope pengirim / IncomingTransfers.
Route::get('/transfer-stok', [StockTransferController::class, 'index'])
    ->name('transfer-stok');
Route::post('/transfer-stok', [StockTransferController::class, 'store'])
    ->name('transfer-stok.store');
Route::post('/transfer-stok/{transfer}/terima', [StockTransferController::class, 'receive'])
    ->whereNumber('transfer')->name('transfer-stok.terima');
Route::post('/transfer-stok/{transfer}/batal', [StockTransferController::class, 'cancel'])
    ->whereNumber('transfer')->name('transfer-stok.batal');
