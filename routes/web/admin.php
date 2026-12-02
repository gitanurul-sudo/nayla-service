<?php

use App\Modules\Consultations\Controllers\AdminConsultationController;
use App\Modules\Customers\Controllers\CustomerController;
use App\Modules\Diagnosis\Controllers\AdminDiagnosisController;
use App\Modules\Diagnosis\Controllers\QuoteController;
use App\Modules\Inventory\Controllers\CatalogMasterController;
use App\Modules\Inventory\Controllers\SparePartController;
use App\Modules\Inventory\Controllers\StockMovementController;
use App\Modules\Inventory\Controllers\StockTransferController;
use App\Modules\Orders\Controllers\AuditLogController;
use App\Modules\Orders\Controllers\CustomerServiceHistoryController;
use App\Modules\Orders\Controllers\DeviceAccessController;
use App\Modules\Orders\Controllers\OrderController;
use App\Modules\Orders\Controllers\OrderCorrectionController;
use App\Modules\Orders\Controllers\OrderIntakeController;
use App\Modules\Orders\Controllers\OrderPhotoController;
use App\Modules\Orders\Controllers\OrderWorkflowController;
use App\Modules\Orders\Controllers\ServiceCategoryController;
use App\Modules\Payments\Controllers\PaymentController;
use App\Modules\Purchases\Controllers\PurchaseController;
use App\Modules\Purchases\Controllers\SupplierController;
use App\Modules\Purchases\Controllers\SupplierReturnController;
use App\Modules\Repairs\Controllers\AdminRepairController;
use App\Modules\Reports\Controllers\AdminDashboardController;
use App\Modules\Reports\Controllers\ReportController;
use App\Modules\Tracking\Controllers\AdminPublicationController;
use App\Modules\Warranties\Controllers\WarrantyClaimController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| ADMIN
|--------------------------------------------------------------------------
| Hanya akun role admin. auth.session mengakhiri session lama
| jika password akun diganti. staff.branch menolak akun tanpa cabang
| valid dan aktif (ADR-001 §7.3 A).
*/

Route::prefix('admin')->name('admin.')->middleware(['auth', 'auth.session', 'role:admin', 'staff.branch'])->group(function () {

    Route::get('/dashboard', [AdminDashboardController::class, 'index'])
        ->name('dashboard');

    Route::get('/pesanan', [OrderController::class, 'index'])
        ->name('pesanan');

    // Penerimaan pesanan (Fase 3.2.4). Sengaja tanpa route edit: data penerimaan terkunci (G12).
    Route::get('/pesanan/tambah', [OrderIntakeController::class, 'create'])
        ->name('pesanan.create');
    Route::post('/pesanan', [OrderIntakeController::class, 'store'])
        ->name('pesanan.store');
    Route::get('/pesanan/{order}', [OrderController::class, 'show'])
        ->whereNumber('order')->name('pesanan.show');

    // Fase 3.2.5 — koreksi beralasan (G12/G12a), foto tambahan (G14a/O5), lihat nilai akses (G1/TS-3).
    // Sengaja tanpa PUT/PATCH/DELETE pada /pesanan/{order} dan tanpa hapus/ganti foto (G12, D2).
    Route::get('/pesanan/{order}/koreksi', [OrderCorrectionController::class, 'edit'])
        ->whereNumber('order')->name('pesanan.koreksi');
    Route::post('/pesanan/{order}/koreksi', [OrderCorrectionController::class, 'update'])
        ->whereNumber('order')->name('pesanan.koreksi.store');
    Route::post('/pesanan/{order}/foto', [OrderPhotoController::class, 'store'])
        ->whereNumber('order')->name('pesanan.foto.store');
    Route::get('/pesanan/{order}/foto/{photo}', [OrderPhotoController::class, 'show'])
        ->whereNumber(['order', 'photo'])->name('pesanan.foto');
    Route::post('/pesanan/{order}/akses', [DeviceAccessController::class, 'reveal'])
        ->whereNumber('order')->middleware('throttle:device-access')->name('pesanan.akses');

    // Fase 3.2.6 — penugasan (D14), transisi status (D11/G11a/O8), prioritas (PRIO-1/1a).
    Route::post('/pesanan/{order}/penugasan', [OrderWorkflowController::class, 'assign'])
        ->whereNumber('order')->name('pesanan.penugasan');
    Route::post('/pesanan/{order}/status', [OrderWorkflowController::class, 'transition'])
        ->whereNumber('order')->name('pesanan.status');
    Route::post('/pesanan/{order}/prioritas', [OrderWorkflowController::class, 'priority'])
        ->whereNumber('order')->name('pesanan.prioritas');

    // Slice 3A — diagnosis: antrean review (+ jumlah untuk polling 60 detik) dan form bersama.
    Route::get('/diagnosis', [AdminDiagnosisController::class, 'index'])
        ->name('diagnosis');
    Route::get('/diagnosis/jumlah', [AdminDiagnosisController::class, 'count'])
        ->name('diagnosis.jumlah');
    Route::get('/pesanan/{order}/diagnosis', [AdminDiagnosisController::class, 'show'])
        ->whereNumber('order')->name('diagnosis.show');
    Route::post('/pesanan/{order}/diagnosis/mulai', [AdminDiagnosisController::class, 'start'])
        ->whereNumber('order')->name('diagnosis.mulai');
    Route::post('/pesanan/{order}/diagnosis/draft', [AdminDiagnosisController::class, 'draft'])
        ->whereNumber('order')->name('diagnosis.draft');
    Route::post('/pesanan/{order}/diagnosis/kirim', [AdminDiagnosisController::class, 'submit'])
        ->whereNumber('order')->name('diagnosis.kirim');
    Route::post('/pesanan/{order}/diagnosis/koreksi', [AdminDiagnosisController::class, 'correct'])
        ->whereNumber('order')->name('diagnosis.koreksi');
    Route::post('/pesanan/{order}/diagnosis/setujui', [AdminDiagnosisController::class, 'approve'])
        ->whereNumber('order')->name('diagnosis.setujui');
    Route::post('/pesanan/{order}/diagnosis/revisi', [AdminDiagnosisController::class, 'revise'])
        ->whereNumber('order')->name('diagnosis.revisi');
    Route::post('/pesanan/{order}/diagnosis/foto', [AdminDiagnosisController::class, 'photos'])
        ->whereNumber('order')->name('diagnosis.foto');

    // Slice 4 — publikasikan update untuk pelanggan (FR-PUB-08).
    Route::post('/pesanan/{order}/publikasi', [AdminPublicationController::class, 'store'])
        ->whereNumber('order')->name('pesanan.publikasi');

    // Slice 5B — perbaikan: daftar perlu tindakan, pemakaian, pengembalian (khusus Admin, 4a),
    // tandai selesai, kembalikan ke teknisi, Siap Diambil (5a).
    Route::get('/perbaikan', [AdminRepairController::class, 'index'])
        ->name('perbaikan');
    Route::post('/pesanan/{order}/pemakaian', [AdminRepairController::class, 'usage'])
        ->whereNumber('order')->name('pesanan.pemakaian');
    Route::post('/pesanan/{order}/pemakaian/{partUsage}/kembali', [AdminRepairController::class, 'returnPart'])
        ->whereNumber(['order', 'partUsage'])->name('pesanan.pemakaian.kembali');
    Route::post('/pesanan/{order}/perbaikan-selesai', [AdminRepairController::class, 'complete'])
        ->whereNumber('order')->name('pesanan.selesai');
    Route::post('/pesanan/{order}/kembalikan-teknisi', [AdminRepairController::class, 'returnToTechnician'])
        ->whereNumber('order')->name('pesanan.kembalikan');
    Route::post('/pesanan/{order}/siap-diambil', [AdminRepairController::class, 'ready'])
        ->whereNumber('order')->name('pesanan.siap-diambil');

    // Slice 6 — pembayaran/refund (append-only) & serah terima (lunas → Selesai otomatis).
    Route::post('/pesanan/{order}/pembayaran', [PaymentController::class, 'store'])
        ->whereNumber('order')->name('pesanan.pembayaran');
    Route::post('/pesanan/{order}/refund', [PaymentController::class, 'refund'])
        ->whereNumber('order')->name('pesanan.refund');
    Route::post('/pesanan/{order}/serah-terima', [PaymentController::class, 'handover'])
        ->whereNumber('order')->name('pesanan.serah-terima');

    // Slice 7B — keputusan klaim garansi (valid → Rp 0 / tidak valid → servis berbayar atau batal).
    Route::post('/pesanan/{order}/klaim-garansi', [WarrantyClaimController::class, 'decide'])
        ->whereNumber('order')->name('pesanan.klaim-garansi');

    // Slice 3B — penawaran (kirim via WhatsApp) dan keputusan pelanggan dicatat Admin.
    Route::post('/pesanan/{order}/penawaran', [QuoteController::class, 'send'])
        ->whereNumber('order')->name('penawaran.kirim');
    Route::post('/pesanan/{order}/penawaran/{quote}/keputusan', [QuoteController::class, 'decide'])
        ->whereNumber(['order', 'quote'])->name('penawaran.keputusan');

    // Riwayat servis profil — milik Orders, hanya cabang login (H1, H2).
    Route::get('/pelanggan/{customer}/riwayat', CustomerServiceHistoryController::class)
        ->whereNumber('customer')->name('pelanggan.riwayat');

    // Manajemen Pelanggan — data global lintas cabang, khusus Admin.
    // Sengaja tanpa route hapus: riwayat servis harus tetap terjaga.
    Route::get('/pelanggan', [CustomerController::class, 'index'])
        ->name('pelanggan');
    Route::get('/pelanggan/tambah', [CustomerController::class, 'create'])
        ->name('pelanggan.create');
    Route::post('/pelanggan', [CustomerController::class, 'store'])
        ->name('pelanggan.store');
    Route::get('/pelanggan/{customer}', [CustomerController::class, 'show'])
        ->whereNumber('customer')->name('pelanggan.show');
    Route::get('/pelanggan/{customer}/edit', [CustomerController::class, 'edit'])
        ->whereNumber('customer')->name('pelanggan.edit');
    Route::put('/pelanggan/{customer}', [CustomerController::class, 'update'])
        ->whereNumber('customer')->name('pelanggan.update');

    // Kategori layanan — data global lintas cabang, khusus Admin (SRS §14.4.1, D6).
    // Sengaja tanpa route hapus: kategori dinonaktifkan agar riwayat pesanan tetap utuh.
    Route::get('/kategori-layanan', [ServiceCategoryController::class, 'index'])
        ->name('kategori-layanan');
    Route::get('/kategori-layanan/tambah', [ServiceCategoryController::class, 'create'])
        ->name('kategori-layanan.create');
    Route::post('/kategori-layanan', [ServiceCategoryController::class, 'store'])
        ->name('kategori-layanan.store');
    Route::get('/kategori-layanan/{serviceCategory}/edit', [ServiceCategoryController::class, 'edit'])
        ->whereNumber('serviceCategory')->name('kategori-layanan.edit');
    Route::put('/kategori-layanan/{serviceCategory}', [ServiceCategoryController::class, 'update'])
        ->whereNumber('serviceCategory')->name('kategori-layanan.update');
    Route::patch('/kategori-layanan/{serviceCategory}/aktifkan', [ServiceCategoryController::class, 'activate'])
        ->whereNumber('serviceCategory')->name('kategori-layanan.activate');
    Route::patch('/kategori-layanan/{serviceCategory}/nonaktifkan', [ServiceCategoryController::class, 'deactivate'])
        ->whereNumber('serviceCategory')->name('kategori-layanan.deactivate');

    // Inventori Dasar — katalog global, stok per cabang (OD-06/07/15), stok cabang lain baca-saja.
    // Sengaja tanpa hapus: sparepart/kategori/model dinonaktifkan; ledger append-only.
    Route::get('/sparepart', [SparePartController::class, 'index'])
        ->name('sparepart');
    Route::get('/sparepart/tambah', [SparePartController::class, 'create'])
        ->name('sparepart.create');
    Route::post('/sparepart', [SparePartController::class, 'store'])
        ->name('sparepart.store');
    Route::get('/sparepart/{sparePart}', [SparePartController::class, 'show'])
        ->whereNumber('sparePart')->name('sparepart.show');
    Route::get('/sparepart/{sparePart}/edit', [SparePartController::class, 'edit'])
        ->whereNumber('sparePart')->name('sparepart.edit');
    Route::put('/sparepart/{sparePart}', [SparePartController::class, 'update'])
        ->whereNumber('sparePart')->name('sparepart.update');
    Route::post('/sparepart/{sparePart}/stok', [StockMovementController::class, 'store'])
        ->whereNumber('sparePart')->name('sparepart.stok');
    Route::get('/master-sparepart', [CatalogMasterController::class, 'index'])
        ->name('master-sparepart');
    Route::post('/master-sparepart/kategori', [CatalogMasterController::class, 'storeCategory'])
        ->name('master-sparepart.kategori.store');
    Route::patch('/master-sparepart/kategori/{category}', [CatalogMasterController::class, 'toggleCategory'])
        ->whereNumber('category')->name('master-sparepart.kategori.toggle');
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

    Route::get('/laporan', [ReportController::class, 'index'])
        ->name('laporan');
    // Slice 8B — laporan tahunan, cetak (PDF via browser) & ekspor CSV (OD-25).
    Route::get('/laporan/tahunan', [ReportController::class, 'annual'])
        ->name('laporan.tahunan');
    Route::get('/laporan/cetak', [ReportController::class, 'print'])
        ->name('laporan.cetak');
    Route::get('/laporan/ekspor', [ReportController::class, 'export'])
        ->name('laporan.ekspor');
    Route::get('/laporan/ekspor-inventori', [ReportController::class, 'exportInventory'])
        ->name('laporan.ekspor-inventori');

    // Halaman dummy Update Status dihapus (follow-up): status diubah dari detail pesanan.
    // URL & nama lama dipertahankan sebagai redirect permanen agar bookmark tidak rusak.
    Route::permanentRedirect('/update-status', '/admin/pesanan')
        ->name('update-status');

    // Audit log cabang ini, baca saja (follow-up keamanan).
    Route::get('/audit-log', [AuditLogController::class, 'index'])
        ->name('audit');

    // Sebelumnya tanpa nama; nama ditambahkan, URL tetap sama.
    Route::get('/konsultasi', [AdminConsultationController::class, 'index'])
        ->name('konsultasi');

    // Slice 2 — foto lampiran (privat, no-store) dan catat kontak WhatsApp (CONSULT-01, OD-19).
    // Sengaja tanpa edit/hapus: data konsultasi tampil persis sesuai kiriman (FR-PUB-04).
    Route::get('/konsultasi/{consultation}/foto', [AdminConsultationController::class, 'photo'])
        ->whereNumber('consultation')->name('konsultasi.foto');
    Route::post('/konsultasi/{consultation}/hubungi', [AdminConsultationController::class, 'contact'])
        ->whereNumber('consultation')->name('konsultasi.hubungi');
});
