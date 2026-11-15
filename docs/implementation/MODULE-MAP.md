# Module Map — Nayla Service

- **Dasar struktur:** SRS v0.6 §16.2 (Modular Monolith, Feature-Based, `app/Modules`) dan
  ARCH-01 (FINAL). Daftar 14 modul **tidak ditambah atau dikurangi**; hal yang tidak tercakup
  ditandai sebagai keputusan terbuka (`OD-xx`, lihat [OPEN-DECISIONS.md](OPEN-DECISIONS.md)).
- **Peta dependency** mengikuti `tests/Unit/Architecture/ModuleDependencyTest.php` (hasil audit
  Fase 1, dijaga otomatis oleh test).
- **Kondisi kode:** commit `08ce48b`.
- Nama tabel memakai baseline 22 tabel (SRS §8). Tabel bertanda `*` adalah kebutuhan v0.6
  yang nama/strukturnya belum final.
- Route dan controller berstatus **usulan** kecuali ditandai *ada*. URL dan nama route yang sudah
  ada tidak boleh berubah.

---

## 1. Audit kondisi kode (commit `08ce48b`)

### 1.1 Sudah benar-benar berfungsi (backend + test)

| Area | Bukti |
|---|---|
| Login/logout staf satu portal, redirect per role, throttling, CSRF, regenerasi session, akun nonaktif ditolak, registrasi publik tertutup | `app/Modules/Authentication/*`, `tests/Feature/Authentication/*` |
| Role `admin`/`teknisi` (extensible), provisioning akun tanpa password hardcoded | `app/Modules/Users/*`, `nayla:staff-create`, `nayla:staff-password` |
| Proteksi halaman staf (`auth`, `auth.session`, `role:*`) | `routes/web/admin.php`, `routes/web/teknisi.php`, `RoleAccessTest` |
| Kerangka modular + test dependency antar-modul | `ModuleDependencyTest` |
| Isolasi database pengujian (`nayla_service_test`) | `tests/TestCase.php`, `TestDatabaseIsolationTest` |
| Tabel di DB development | `users` (2 akun: 1 admin, 1 teknisi), `sessions`, `password_reset_tokens`, `cache`, `cache_locks`, `jobs`, `job_batches`, `failed_jobs`, `migrations` |

### 1.2 Baru tampilan frontend (data dummy / JavaScript / localStorage)

| Halaman | View | Controller (*ada*) | Catatan ketidaksesuaian dengan SRS |
|---|---|---|---|
| Beranda publik (profil, layanan, lokasi, konsultasi, cek status) | `customer/home` + `customer/sections/*` | `customer\homeController` | Cek status memakai localStorage; masih ada tombol setuju/tolak penawaran (alur token lama, OD-33) |
| Dashboard Admin | `admin/dashboard` | `Reports\AdminDashboardController` | Filter periode tidak lengkap; tidak ada "Belum Ditentukan" |
| Pesanan | `admin/pesanan` | `Orders\OrderController` | Modal 5 field; belum ada kelengkapan, kondisi fisik, foto wajib, akses perangkat, mode servis, penugasan; format nota `NS-241048` |
| Konsultasi Admin | `admin/konsultasi` | `Consultations\AdminConsultationController` | Status kontak di localStorage |
| Update Status | `admin/update-status` | `Orders\OrderStatusController` | Label status tidak sama dengan §7.1; data diagnosis dari localStorage |
| Pelanggan | `admin/pelanggan` | `Customers\CustomerController` | Dummy |
| Laporan | `admin/laporan` | `Reports\ReportController` | Tombol "Ekspor CSV" (SRS: Excel & PDF) |
| Dashboard Teknisi | `teknisi/dashboard` | `Repairs\TechnicianDashboardController` | Masih ada card "Rata-rata Diagnosis" & "Tepat Waktu" (DEC-08 meminta dihapus/diganti) |
| Antrean Saya | `teknisi/antrean` | `Repairs\TechnicianQueueController` | Masih "Estimasi Selesai"; label status tugas belum sesuai §7.2 |
| Diagnosis Perangkat | `teknisi/diagnosis` | `Diagnosis\DiagnosisController` | Draft di localStorage satu kunci; belum ada field komponen & rekomendasi |
| Riwayat Pekerjaan | `teknisi/riwayat` | `Diagnosis\WorkHistoryController` | Dummy |

### 1.3 Backend parsial

| Area | Kondisi |
|---|---|
| POST konsultasi | `Consultations\PublicConsultationController@store` + `StoreConsultationRequest` memvalidasi lalu redirect; **tidak menyimpan**, **belum ada throttle** (§9.3) |

### 1.4 Belum ada sama sekali

Halaman dan backend: Inventori/Sparepart, Pembelian, Retur Supplier, Pembayaran, Serah Terima,
Garansi/Klaim, pengelolaan kategori, detail pesanan, detail pelanggan, penugasan teknisi, tracking
berbasis data, notifikasi in-app, audit log, penyimpanan file privat, ekspor laporan.

### 1.5 Kode lama yang perlu dipindahkan / diintegrasikan

| Item | Tindakan yang direkomendasikan | Keputusan |
|---|---|---|
| `app/Http/Controllers/customer/homeController.php` (namespace huruf kecil) | Pindah ke modul pemilik halaman publik | OD-20 |
| View yatim: `pilih-akses`, `auth/register`, `customer/konsultasi`, `customer/layanan`, `customer/lokasi`, `customer/status`, `welcome` | Tetap disimpan sampai ada persetujuan penghapusan | Disetujui dipertahankan |
| Data dummy JS / `@php` di semua halaman staf | Diganti data dari controller per vertical slice, dengan bentuk data yang sama agar desain tidak berubah | Keputusan #5 (bertahap per fase) |
| localStorage (konsultasi, diagnosis, update-status, status pelanggan) | Dihapus per halaman saat modulnya dikerjakan | — |

---

## 2. Peta dependency (dijaga `ModuleDependencyTest`)

```
Authentication → Users
Users, Customers, Consultations → (tidak bergantung modul lain)
Orders        → Customers, Users
Diagnosis     → Orders, Users, Inventory
Tracking      → Orders, Diagnosis
Inventory     → Orders
Repairs       → Orders, Diagnosis, Inventory
Purchases     → Inventory, Orders
SupplierReturns → Purchases, Inventory
Payments      → Orders, Diagnosis
Warranties    → Orders, Inventory, Diagnosis
Reports       → semua modul bisnis (hanya baca)
app/Support   → dipakai semua modul; tidak bergantung modul mana pun
```

Titik rawan siklus (sudah dirancang): Orders membutuhkan fakta "penawaran disetujui"
(Diagnosis) dan "pembayaran lunas" (Payments) untuk transisi status. Solusi: interface kecil di
`Orders/Contracts` yang diimplementasikan Diagnosis/Payments (dependency inversion), sehingga
Orders tidak meng-import keduanya.

Aturan kepemilikan tabel: modul tidak mengakses tabel milik modul lain secara langsung
(`ModuleDependencyTest::TABLE_OWNERS`). Tabel baru wajib didaftarkan saat migration dibuat.

**Cabang (OD-01, OD-34, OD-35 FINAL):** tabel `branches` dimiliki `app/Support`. Modul bisnis
mengisi dan menyaring `branch_id` hanya melalui resolver dan scope dari `app/Support`, sehingga
tidak ada modul yang mengakses `branches` secara langsung dan tidak muncul dependency antar-modul
baru. Dua resolver dipisahkan (ADR-001 §7.3): **`StaffBranchContext`** untuk proses staf (cabang
hanya dari `users.branch_id`, tanpa fallback, ditolak bila kosong/tidak valid) dan
**`PublicBranchContext`** untuk proses publik Customer (satu-satunya cabang aktif, gagal tertutup
bila 0 atau >1, input Customer tidak otoritatif). Daftar tabel ber-`branch_id`: ADR-001 §7.1.

---

## 3. Modul

Format per modul: tanggung jawab · aktor · requirement · input/output · entitas · relasi ·
route/controller · status.

### 3.1 Authentication — **SELESAI (Fase 1.2)**
- **Tanggung jawab:** login/logout staf, redirect per role, throttling, middleware role.
- **Aktor:** Admin, Teknisi.
- **Requirement:** §9.3, §16.15, §16.3 (portal tunggal).
- **Entitas:** memakai `users`, `sessions`, `password_reset_tokens`.
- **Route (*ada*):** `GET /login` (`login`), `POST /login` (`login.attempt`), `POST /logout`
  (`logout`), `GET /register` → redirect `/login` (`register`).
- **Sisa:** policy per data ada di modul pemilik data, bukan di sini.

### 3.2 Users — **SELESAI sebagian**
- **Tanggung jawab:** akun staf, role, status aktif, provisioning; daftar nama teknisi opsional.
- **Aktor:** Admin (provisioning via CLI pada V1).
- **Requirement:** §16.3, TECH-ACCOUNT-01, DEC-15, ADR-001 §3.
- **Entitas:** `users` (*ada*; `branch_id` nullable ditambahkan di fondasi 2.1 — OD-35 FINAL:
  akun Admin dan Teknisi yang ada dihubungkan ke cabang `NS01` tanpa mengubah data lain);
  daftar nama teknisi* (OD-21).
- **Provisioning:** `nayla:staff-create` akan mengisi `branch_id` akun baru lewat konteks
  sistem/CLI (ADR-001 §7.3 C): kode cabang eksplisit harus ditemukan dan aktif (tidak
  ditemukan/nonaktif → gagal); tanpa opsi → satu-satunya cabang aktif, gagal tertutup bila jumlah
  cabang aktif bukan tepat satu; cabang ditentukan sebelum akun dibuat. Akun staf tidak pernah
  dibuat tanpa `branch_id` valid. Users tidak mengakses tabel `branches` langsung.
- **Route:** belum ada UI pengelolaan akun (tidak diminta pada V1).
- **Sisa:** OD-21 (nama teknisi opsional), `branch_id` saat multi-cabang (ADR-001 §5).

### 3.3 Customers
- **Tanggung jawab:** profil pelanggan servis, pencocokan WA ternormalisasi, statistik pelanggan.
- **Aktor:** Admin.
- **Requirement:** FR-ADM-CUS-01..09, FR-ADM-ORD-08, AT-03.
- **Input/output:** dibuat/ditautkan saat pesanan dibuat (bukan dari konsultasi); daftar, filter,
  detail, statistik.
- **Entitas:** `customers` (nomor WA ternormalisasi ber-index, **bukan unique**).
- **Relasi:** dipakai Orders (1:N), dibaca Reports.
- **Route usulan:** `GET /admin/pelanggan` (`admin.pelanggan`, *ada*),
  `GET /admin/pelanggan/{customer}` (`admin.pelanggan.show`).
- **Cabang:** `branch_id` tergantung OD-02 (ADR-001 §7.1).
- **Status:** FRONTEND SAJA. Terblokir OD-02.

### 3.4 Consultations
- **Tanggung jawab:** form konsultasi publik, daftar & detail Admin, status Belum/Sudah
  Dihubungi, tombol Hubungi via WhatsApp.
- **Aktor:** Pelanggan (kirim), Admin (kelola).
- **Requirement:** FR-PUB-02..06, FR-ADM-CON-01..04, §16.8, CONSULT-01, AT-01, §16.16 #6–#7.
- **Input:** nama, WA, model HP, keluhan, foto opsional, persetujuan. **Output:** kartu ringkasan,
  daftar, detail, tautan WhatsApp.
- **Entitas:** `consultations` (+ status, `contacted_at`, `contacted_by`), riwayat upaya kontak*
  (OD-19), file foto privat.
- **Relasi:** tidak bergantung modul lain (FR-PUB-06).
- **Route:** `POST /customer/konsultasi` (*ada*), `GET /customer/konsultasi/sukses` (*ada*),
  `GET /admin/konsultasi` (*ada*); usulan `GET /admin/konsultasi/{consultation}`,
  `POST /admin/konsultasi/{consultation}/hubungi` (catat kontak lalu redirect ke WhatsApp),
  foto via route file privat.
- **Cabang:** `consultations.branch_id` wajib; form publik memakai `PublicBranchContext`
  (satu-satunya cabang aktif = `NS01`; gagal tertutup bila 0 atau >1; `branch_id` dari input
  Customer diabaikan). Sisi Admin memakai `StaffBranchContext`. Pengarahan ke cabang saat
  multi-cabang: OD-04.
- **Status:** FRONTEND + validasi. Terblokir OD-10, OD-19 (OD-04 tidak memblokir V1).

### 3.5 Orders
- **Tanggung jawab:** penerimaan perangkat, nomor nota, mode Ditunggu/Ditinggal, akses perangkat
  terenkripsi, foto per tahap, penugasan & prioritas, transisi status servis + riwayat,
  pembatalan, serah terima (keputusan terkunci), kategori layanan (keputusan terkunci).
- **Aktor:** Admin; Teknisi (melihat pesanan yang relevan, foto tahap lain).
- **Requirement:** FR-ADM-ORD-01..09, FR-ADM-STS-01, 08..12, FR-TEK-ANT-02/04/05, §7.1, §9.1,
  §14.2.1, §14.2.4–§14.2.6, §16.4, §16.10, §16.12, AT-02, AT-04, AT-05, AT-12, AT-15,
  AT-21..24.
- **Input:** data pelanggan & perangkat, keluhan, kelengkapan, kondisi fisik, foto penerimaan,
  metode akses + nilai rahasia + persetujuan akses, mode servis, layanan awal, teknisi & prioritas.
  **Output:** nomor nota, daftar & detail pesanan, riwayat status, antrean.
- **Entitas:** `order_number_sequences`, `orders`, `order_photos`, `order_assignments`,
  `order_status_histories`, `device_handovers`, `service_categories`*.
- **Relasi:** → Customers, Users. Membaca fakta Diagnosis/Payments lewat `Orders/Contracts`.
- **Route:** `GET /admin/pesanan` (*ada*), `GET /admin/update-status` (*ada*); usulan
  `POST /admin/pesanan` (`admin.pesanan.store`), `GET /admin/pesanan/{order}`
  (`admin.pesanan.show`), `POST /admin/pesanan/{order}/penugasan`,
  `POST /admin/pesanan/{order}/status`, `POST /admin/pesanan/{order}/serah-terima`,
  `POST /admin/pesanan/{order}/akses-perangkat/lihat` (pencatatan akses tanpa nilai).
- **Service usulan (SRS §2.3):** `OrderIntakeService`, `OrderNumberGenerator`,
  `StatusTransitionService`, `AssignmentService`.
- **Cabang:** `orders.branch_id` wajib (diisi `StaffBranchContext` dari akun Admin, bukan input
  form; tracking publik memakai `PublicBranchContext`); tabel turunan pesanan
  mewarisi lewat `order_id`; `order_number_sequences` tergantung OD-03; `service_categories`
  tergantung OD-07.
- **Status:** FRONTEND SAJA. Terblokir OD-02, OD-03, OD-10, OD-12, OD-14 (+ fondasi 2.1).

### 3.6 Diagnosis (termasuk Quote — keputusan Fase 0 #3)
- **Tanggung jawab:** satu diagnosis per pesanan dengan banyak versi, draft, kirim ke Admin,
  review/revisi, kebutuhan sparepart (tidak mengurangi stok), penawaran berversi, pencatatan
  keputusan pelanggan manual, riwayat pekerjaan teknisi.
- **Aktor:** Teknisi (isi, draft, kirim), Admin (isi/lanjutkan, review, harga final, catat keputusan).
- **Requirement:** §6.3, §6.4, §7.2, §16.5–§16.7, FR-ADM-STS-02..07, FR-PUB-11/12, FR-TEK-DSH-10/11,
  FR-TEK-ANT-06/09/11, APPROVAL-01, AT-06..10, AT-12, AT-16, AT-20.
- **Input:** temuan, komponen, rekomendasi, estimasi biaya teknisi & durasi, foto diagnosis,
  catatan revisi, harga final, keputusan (metode, waktu, catatan). **Output:** versi diagnosis,
  status tugas, penawaran resmi.
- **Entitas:** `diagnoses` (unique `order_id`), `diagnosis_versions`, `diagnosis_part_needs`,
  `quotes`, `quote_decisions` (+metode, catatan, admin). `quote_approval_tokens` **tidak dibuat**.
- **Relasi:** → Orders, Users, Inventory (katalog untuk kebutuhan part).
- **Route:** `GET /teknisi/diagnosis` (*ada*, akan menerima `{order}`), `GET /teknisi/riwayat`
  (*ada*); usulan `PUT /teknisi/diagnosis/{order}` (simpan draft), `POST /teknisi/diagnosis/{order}/kirim`,
  sisi Admin di Update Status: `POST /admin/pesanan/{order}/diagnosis/review`,
  `POST /admin/pesanan/{order}/penawaran`, `POST /admin/pesanan/{order}/keputusan`.
- **Status:** FRONTEND SAJA. Terblokir OD-10, OD-13, OD-23, OD-26.

### 3.7 Repairs
- **Tanggung jawab:** pekerjaan perbaikan setelah persetujuan, pencatatan pemakaian sparepart
  (lewat Inventory), laporan kerusakan tambahan, penanda perbaikan teknis selesai; pemilik halaman
  Dashboard Teknisi dan Antrean Saya (keputusan Fase 1.1, mencegah siklus Diagnosis ↔ Repairs).
- **Aktor:** Teknisi, Admin.
- **Requirement:** FR-TEK-DSH-01..09/12, FR-TEK-ANT-01/03/07/08/10/12, §14.4.4, §16.6,
  AT-28, AT-29.
- **Entitas:** belum ada rancangan di 22 tabel (OD-29); memakai `stock_movements` via Inventory.
- **Relasi:** → Orders, Diagnosis, Inventory.
- **Route:** `GET /teknisi/dashboard`, `GET /teknisi/antrean` (*ada*); usulan
  `POST /teknisi/pesanan/{order}/pemakaian`, `POST /teknisi/pesanan/{order}/selesai-teknis`,
  `POST /teknisi/pesanan/{order}/kerusakan-tambahan`.
- **Status:** FRONTEND SAJA. Terblokir OD-22, OD-29.

### 3.8 Inventory
- **Tanggung jawab:** master sparepart, kategori sparepart, model HP & kompatibilitas, ledger
  mutasi stok (masuk, pemakaian, pengembalian, penyesuaian, rusak), stok minimum & alert,
  hak akses harga modal.
- **Aktor:** Admin (semua), Teknisi (lihat katalog & stok, catat pemakaian order yang relevan).
- **Requirement:** FR-ADM-INV-01..11, §14.4.1–§14.4.9, §16.9 (pcs, pemakaian), §9.1 stok,
  AT-13, AT-26, AT-29..34, AT-36.
- **Entitas:** `spare_parts`, `spare_part_categories`*, `device_models`, `spare_part_device_model`,
  `stock_movements` (append-only, `unit_cost` snapshot, idempotency key, referensi koreksi).
- **Relasi:** → Orders. Dipakai Diagnosis, Repairs, Purchases, SupplierReturns, Warranties.
- **Route usulan:** `/admin/sparepart` (CRUD), `/admin/stok/mutasi` (ledger + filter + pagination),
  `/admin/stok/penyesuaian`, katalog read-only untuk teknisi.
- **Service usulan:** `StockMovementService` (SRS §2.3).
- **Cabang:** `stock_movements.branch_id` wajib; stok selalu per cabang; `spare_parts`/saldo stok
  tergantung OD-06; kategori & model HP tergantung OD-07.
- **Status:** BELUM. Terblokir OD-06, OD-07, OD-15, OD-17.

### 3.9 Purchases
- **Tanggung jawab:** pembelian multi-item per nota, pembelian mendadak 1 pcs terhubung ke
  Order ID, harga modal terkini = pembelian terakhir, menambah stok via Inventory.
- **Aktor:** Admin saja.
- **Requirement:** §14.4.3, §16.9, DEC-28, AT-27, §16.16 #10–#11.
- **Entitas:** `purchases`* (`branch_id` wajib), `purchase_items`* (mewarisi), supplier* (OD-16).
- **Relasi:** → Inventory, Orders (opsional).
- **Route usulan:** `/admin/pembelian` (daftar, buat, detail).
- **Status:** BELUM.

### 3.10 SupplierReturns
- **Tanggung jawab:** retur ke supplier, barang retur dipisahkan dari stok tersedia, hasil tukar /
  uang kembali (pengembalian pembelian, bukan pendapatan servis) / ditolak.
- **Aktor:** Admin saja.
- **Requirement:** §16.9 (retur), §16.16 #13.
- **Entitas:** `supplier_returns`* (`branch_id` wajib) + item* (mewarisi).
- **Relasi:** → Purchases, Inventory.
- **Route usulan:** `/admin/retur-supplier`.
- **Status:** BELUM. Terblokir OD-16, OD-17.

### 3.11 Payments
- **Tanggung jawab:** pembayaran DP/pelunasan, refund sebagai transaksi terpisah, idempotency,
  status pembayaran dihitung (Belum Dibayar / DP-Sebagian / Sudah Dibayar), refund pembatalan.
- **Aktor:** Admin.
- **Requirement:** §9.2, FR-ADM-STS-10/11, §14.3.6, §16.10, DEC-12, DEC-16, DEC-24, AT-14, AT-15.
- **Entitas:** `payments` (jenis pembayaran/refund, DECIMAL(12,2), tanggal diterima, idempotency key,
  `branch_id` wajib dan harus sama dengan cabang pesanan — untuk laporan kas per cabang).
- **Relasi:** → Orders, Diagnosis (total tagihan = penawaran disetujui terakhir).
- **Route usulan:** `POST /admin/pesanan/{order}/pembayaran`, `POST /admin/pesanan/{order}/refund`.
- **Service usulan:** `PaymentService`.
- **Status:** BELUM.

### 3.12 Warranties
- **Tanggung jawab:** masa garansi per item sparepart/pesanan (tersimpan, tidak berubah),
  klaim garansi (pemeriksaan teknisi, keputusan Admin, tindakan gratis bagi pelanggan, biaya &
  stok tetap dicatat).
- **Aktor:** Admin, Teknisi.
- **Requirement:** §14.3.1–§14.3.5, §16.11, DEC-21..23, AT-25.
- **Entitas:** garansi item*, klaim garansi*.
- **Relasi:** → Orders, Inventory, Diagnosis.
- **Route usulan:** `/admin/garansi`, klaim terhubung ke `/admin/pesanan/{order}`.
- **Status:** BELUM. Terblokir OD-18.

### 3.13 Reports
- **Tanggung jawab:** Dashboard Admin (keputusan terkunci), laporan Pemasukan Kas, Laba Kotor,
  inventori, grafik & perbandingan periode, laporan tahunan, ekspor.
- **Aktor:** Admin.
- **Requirement:** FR-ADM-DSH-01..07, FR-ADM-REP-01..07, §14.2.3, §15, §16.13, AT-17, AT-35,
  AT-37, AT-38.
- **Entitas:** tidak punya tabel; query baca (`DashboardStatsQuery`, `ReportQuery` — SRS §2.3).
- **Relasi:** membaca semua modul bisnis; tidak ada modul yang bergantung pada Reports.
- **Route:** `GET /admin/dashboard`, `GET /admin/laporan` (*ada*); usulan `GET /admin/laporan/ekspor`.
- **Status:** FRONTEND SAJA. Terblokir OD-11, OD-25.

### 3.14 Tracking
- **Tanggung jawab:** draft & publikasi status/pesan untuk pelanggan, halaman tracking publik
  dengan nomor nota yang hanya menampilkan data terpublikasi.
- **Aktor:** Admin (publikasi), Pelanggan (lihat).
- **Requirement:** FR-PUB-07..09, FR-ADM-STS-06, AT-08, AT-10, AT-24.
- **Entitas:** `order_publications`.
- **Relasi:** → Orders, Diagnosis.
- **Route usulan:** `GET /customer/status` saat ini redirect ke `/#cek-status` (*ada*, tidak diubah);
  pencarian tracking publik (mis. `GET /lacak?nota=…`) + throttle; Admin:
  `POST /admin/pesanan/{order}/publikasi`.
- **Status:** FRONTEND SAJA. Terkait OD-05, OD-32, OD-33.

### 3.15 `app/Support` (bukan modul)
- **Tanggung jawab lintas modul** (disetujui Fase 0 #2): **fondasi cabang (OD-01 FINAL)** —
  tabel & model `branches`; resolver `StaffBranchContext` (+ middleware cabang staf) dan
  `PublicBranchContext` yang dipisahkan (aturan: §2 di atas, ADR-001 §7.3); scope query cabang
  terpusat (konteks staf); audit log; controller file privat berotorisasi; normalisasi nomor WA;
  pembuat tautan WhatsApp; helper enkripsi rahasia.
- **Entitas:** `branches` (V1: satu baris `NS01` / `Nayla Service – Cabang ITC` / aktif,
  disisipkan oleh migration — OD-34 FINAL, ADR-001 §7.2), `audit_logs` (`branch_id` nullable).
- **Migration fondasi (A → B → C):** A `create_branches_table`, B `add_branch_id_to_users_table`,
  C `assign_existing_staff_to_first_branch`. Spesifikasi tunggal: ADR-001 §7.2 (ringkasan aturan:
  OD-34 untuk A, OD-35 untuk C).
- **Relasi:** dipakai semua modul; tidak bergantung modul mana pun. Tidak ada UI cabang.
- **Status:** BELUM (folder belum dibuat). Keputusan fondasi lengkap (OD-01, OD-34, OD-35 FINAL);
  siap diimplementasikan setelah persetujuan.

### 3.16 Di luar 14 modul (perlu keputusan)

| Fitur | Kondisi | Keputusan |
|---|---|---|
| Company profile / beranda publik (FR-PUB-01) | `customer\homeController` di `app/Http` | OD-20 |
| Deployment, backup/restore (§16.14) | belum ada | fase deployment (OD-27) |

---

## 4. Ringkasan status per modul

| Modul | Frontend | Backend | Database | Test | Status |
|---|---|---|---|---|---|
| Authentication | Ada | Ada | `users`, `sessions` | Ada | SELESAI |
| Users | — (CLI) | Ada (sebagian) | `users` | Ada | SELESAI SEBAGIAN |
| Customers | Dummy | Belum | Belum | Belum | FRONTEND SAJA |
| Consultations | Ada (form) + Dummy (admin) | Parsial (validasi) | Belum | Parsial | FRONTEND + VALIDASI |
| Orders | Dummy (field kurang) | Belum | Belum | Belum | FRONTEND SAJA |
| Diagnosis | Dummy | Belum | Belum | Belum | FRONTEND SAJA |
| Repairs | Dummy | Belum | Belum | Belum | FRONTEND SAJA |
| Inventory | Belum | Belum | Belum | Belum | BELUM |
| Purchases | Belum | Belum | Belum | Belum | BELUM |
| SupplierReturns | Belum | Belum | Belum | Belum | BELUM |
| Payments | Dummy (di Update Status) | Belum | Belum | Belum | BELUM |
| Warranties | Belum | Belum | Belum | Belum | BELUM |
| Reports | Dummy | Belum | — | Belum | FRONTEND SAJA |
| Tracking | Dummy | Belum | Belum | Belum | FRONTEND SAJA |
