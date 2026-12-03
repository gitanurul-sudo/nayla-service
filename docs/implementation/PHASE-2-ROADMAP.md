# Phase 2 Roadmap — Nayla Service

- **Acuan:** SRS v0.6 §12 (tahapan implementasi), §16.2 (Modular Monolith), §16.18 (audit
  sebelum implementasi), ADR-001, [REQUIREMENT-MATRIX.md](REQUIREMENT-MATRIX.md),
  [MODULE-MAP.md](MODULE-MAP.md), [OPEN-DECISIONS.md](OPEN-DECISIONS.md).
- **Kondisi awal:** commit `08ce48b` — hanya Authentication & Authorization yang berfungsi.
- **Status dokumen:** rencana. Pembaruan 16 November 2026: fondasi 2.1 selesai (`f49bb3e`),
  Customers Fase 3.1 selesai (`dbfab56`); Slice 1 dirinci sebagai Fase 3.2 di
  [PHASE-3.2-ORDERS-SPEC.md](PHASE-3.2-ORDERS-SPEC.md) (belum diimplementasikan).

---

## 1. Prinsip urutan

1. **Ikuti alur data SRS** (§3, §12): data dibuat di hulu (penerimaan pesanan) sebelum dipakai di
   hilir (diagnosis → persetujuan → perbaikan & stok → pembayaran & serah terima → laporan).
   Reports dikerjakan terakhir karena hanya membaca data transaksi.
2. **`orders` adalah pusat transaksi** (§8): hampir semua modul bergantung pada Orders
   (lihat peta dependency). Modul hilir tidak bisa diuji end-to-end sebelum pesanan nyata ada.
3. **Per modul, diuji sebelum pindah** (§12 "Aturan pengerjaan"): setiap slice selesai dengan
   test hijau, review, dan persetujuan sebelum slice berikutnya.
4. **Vertical slice**: setiap slice mencakup migration → model → service/action → policy →
   controller/request → menghubungkan halaman Blade yang sudah ada (desain dipertahankan,
   data dummy diganti) → test.
5. **Keputusan dulu, migration kemudian** (§11.5, §14.5.3): slice tidak dimulai sebelum keputusan
   pemblokirnya (OD-xx) diambil.
6. **Kesiapan multi-cabang** (ADR-001 §4, §7) diterapkan sejak migration pertama — **OD-01 FINAL**:
   tabel `branches` dengan satu cabang aktif dan `branch_id` pada tabel relevan, tanpa UI cabang,
   tanpa Owner, tanpa fitur multi-cabang.

## 2. Gambaran urutan

| Urutan | Slice | Modul utama | Tahap SRS §12 |
|---|---|---|---|
| 2.0 | Keputusan pemblokir slice 1 | — | Tahap 0 |
| 2.1 | Fondasi bersama (termasuk fondasi cabang) | `app/Support` | Tahap 1 |
| **2.2** | **Slice 1 — Penerimaan Pesanan → Antrean Teknisi** | Customers, Orders (+ Repairs untuk antrean) | Tahap 2 |
| 2.3 | Slice 2 — Konsultasi Publik → Konsultasi Admin | Consultations | Tahap 2 |
| 2.4 | Slice 3 — Diagnosis bersama, review, penawaran, keputusan pelanggan | Diagnosis | Tahap 3 |
| 2.5 | Slice 4 — Transisi status, publikasi, tracking pelanggan | Orders, Tracking | Tahap 4 |
| 2.6 | Slice 5 — Inventori, pembelian, perbaikan & pemakaian sparepart | Inventory, Purchases, Repairs | Tahap 5 |
| 2.7 | Slice 6 — Pembayaran, serah terima, pembatalan, penghapusan akses perangkat | Payments, Orders | Tahap 5 |
| 2.8 | Slice 7 — Retur supplier, garansi & klaim | SupplierReturns, Warranties | Tahap 5 |
| 2.9 | Slice 8 — Dashboard, pelanggan, laporan, tahunan, ekspor | Reports, Customers | Tahap 6 |
| 2.10 | Hardening — keamanan, concurrency, backup/restore, E2E | Semua | Tahap 7 |

Slice 2 (Konsultasi) tidak bergantung pada modul lain (FR-PUB-06) sehingga dapat dikerjakan
segera setelah Slice 1, atau lebih dulu bila keputusan Slice 1 belum siap (lihat §5).

---

## 3. Rincian slice

### 2.0 — Keputusan pemblokir
- **Sudah FINAL:** OD-01 (fondasi cabang sejak V1), OD-34 (cabang `NS01` /
  `Nayla Service – Cabang ITC` / aktif), OD-35 (akun Admin & Teknisi yang ada dihubungkan ke `NS01`).
- **Fondasi 2.1:** tidak ada keputusan pemblokir yang tersisa.
- **Slice 1 (Fase 3.2):** OD-02, OD-03, OD-22 FINAL; OD-07, OD-10, OD-12, OD-15 FINAL sebagian;
  OD-14 bisnis FINAL, teknis OPEN; OD-21 DITUNDA (status definitif: OPEN-DECISIONS.md). Keputusan
  yang masih memblokir tiap sub-slice: PHASE-3.2-ORDERS-SPEC.md §8.

### 2.1 — Fondasi bersama (`app/Support`) — fondasi cabang SELESAI (`f49bb3e`)
- **Fondasi cabang (OD-01, OD-34, OD-35 FINAL; ADR-001 §7.2–§7.4):**
  - Migration A `create_branches_table`: buat tabel `branches` bila belum ada; `NS01` belum ada →
    sisipkan `Nayla Service – Cabang ITC` / aktif; `NS01` sudah ada → validasi nama persis (ketat,
    di PHP) dan status aktif, berbeda → gagal dengan pesan jelas, data cabang tidak diubah.
  - Migration B `add_branch_id_to_users_table`: `users.branch_id` nullable + foreign key ke
    `branches.id` (`ON DELETE RESTRICT`) + index (struktur `users` saja, tanpa mengubah data akun).
  - Migration C `assign_existing_staff_to_first_branch` (data `branch_id` saja, satu transaksi,
    validasi dulu baru menulis): `NS01` harus ada, aktif, nama persis; role tak dikenal → gagal;
    per role hitung **total** akun (tanpa ID hardcoded): 0 → lewati; tepat 1 → NULL diisi `NS01`,
    sudah `NS01` tidak diubah, cabang lain gagal; lebih dari 1 → gagal (walaupun sebagian/seluruhnya
    sudah `NS01`); update hanya `branch_id` lewat query builder dengan syarat `branch_id IS NULL`;
    bandingkan `email`/`password`/`role`/`is_active`/`updated_at` sebelum-sesudah, selisih → rollback.
  - `StaffBranchContext` (konteks staf): cabang hanya dari `users.branch_id`; NULL, cabang tidak
    ditemukan, atau nonaktif → akses ditolak; tanpa fallback. Ditegakkan oleh middleware cabang staf
    pada grup `/admin/*` dan `/teknisi/*`.
  - `PublicBranchContext` (konteks publik Customer): satu-satunya cabang aktif; 0 atau >1 → gagal
    tertutup; `branch_id` dari input Customer diabaikan.
  - Scope query cabang terpusat (memakai konteks staf) untuk dipakai modul bisnis.
  - `nayla:staff-create` mengisi `branch_id` akun baru: kode cabang eksplisit harus ditemukan dan
    aktif (tidak ditemukan/nonaktif → gagal); tanpa opsi → satu-satunya cabang aktif, gagal tertutup
    bila jumlah cabang aktif bukan tepat satu; cabang ditentukan sebelum akun dibuat; akun tidak
    pernah dibuat tanpa `branch_id` valid.
  - `ModuleDependencyTest::TABLE_OWNERS`: `branches` → `Support`.
- **Komponen lain:** normalisasi nomor WhatsApp; pembuat tautan WhatsApp (§16.8); penyimpanan file
  privat + controller akses berotorisasi (§16.15, TECH-04); audit log tanpa secret (§9.3, §16.15,
  `branch_id` nullable); helper enkripsi untuk rahasia akses perangkat (§16.12).
- **Tabel:** `branches`, `users.branch_id`, `audit_logs`.
- **Test:**
  - `BranchInitializationTest` (Migration A):

    | # | Kondisi | Hasil yang diharapkan |
    |---|---|---|
    | A1 | DB baru | `NS01` / `Nayla Service – Cabang ITC` / aktif tersimpan persis |
    | A2 | Dijalankan ulang, `NS01` sudah benar | Tidak ada perubahan, tidak ada duplikat |
    | A3 | `NS01` ada dengan nama berbeda | Gagal dengan pesan jelas; data cabang tidak berubah |
    | A4 | `NS01` ada dengan nama beda huruf besar/kecil atau "-" sebagai ganti "–" | Gagal; data cabang tidak berubah |
    | A5 | `NS01` ada tetapi nonaktif | Gagal dengan pesan jelas; status tidak berubah |
    | A6 | Tabel `branches` sudah ada (kegagalan sebagian sebelumnya) | Tidak error karena tabel; aturan A1–A5 tetap berlaku |

  - `StaffBranchAssignmentMigrationTest` (Migration C). Setiap kasus "gagal" juga memverifikasi
    tidak ada satu pun baris `users` yang berubah (snapshot seluruh kolom sebelum/sesudah):

    | # | Kondisi awal | Hasil yang diharapkan |
    |---|---|---|
    | C1 | Tanpa akun | Berhasil, tanpa perubahan |
    | C2 | 1 admin NULL + 1 teknisi NULL | Berhasil; keduanya `NS01`; `email`/`password`/`role`/`is_active`/`updated_at` identik |
    | C3 | 1 admin `NS01` | Berhasil, tanpa perubahan |
    | C4 | 1 admin `NS01` + 1 teknisi NULL | Berhasil; hanya teknisi diisi `NS01` |
    | C5 | 1 admin `NS01` + 1 admin NULL | **Gagal** |
    | C6 | 2 admin `NS01` | **Gagal** |
    | C7 | 2 admin NULL | **Gagal** |
    | C8 | 1 admin NULL + 2 teknisi NULL | **Gagal** (admin juga tidak diisi) |
    | C9 | 1 admin cabang lain | **Gagal** |
    | C10 | Akun dengan role tak dikenal | **Gagal** |
    | C11 | `NS01` tidak ada / nonaktif / nama berbeda | **Gagal** |
    | C12 | Dijalankan ulang setelah C2 | Berhasil, tanpa perubahan |
    | C13 | Pesan kegagalan | Memuat penyebab dan jumlah per kategori; tidak memuat email lengkap atau hash |
  - `StaffBranchContextTest`: admin/teknisi dengan `branch_id` NULL → ditolak dan sesi diakhiri;
    cabang nonaktif atau tidak ditemukan → ditolak; **tidak ada fallback** walaupun hanya ada satu
    cabang aktif; akun dengan cabang valid → diizinkan.
  - `PublicBranchContextTest`: tepat satu cabang aktif → dipakai; 0 atau 2 cabang aktif → gagal
    tertutup tanpa menyimpan data; `branch_id` dari input diabaikan.
  - `StaffProvisioningBranchTest` (`nayla:staff-create`; setiap kasus "gagal" memverifikasi tidak
    ada akun yang dibuat):

    | # | Kondisi | Hasil yang diharapkan |
    |---|---|---|
    | P1 | `--branch=NS01` (aktif) | Akun dibuat dengan `branch_id` = `NS01` |
    | P2 | `--branch` kode tidak ditemukan | **Gagal** |
    | P3 | `--branch` kode cabang nonaktif | **Gagal** |
    | P4 | Tanpa opsi, tepat satu cabang aktif | Akun dibuat dengan cabang tersebut |
    | P5 | Tanpa opsi, 0 cabang aktif | **Gagal** |
    | P6 | Tanpa opsi, 2 cabang aktif | **Gagal** |
    | P7 | Semua kasus berhasil | `branch_id` tidak pernah NULL; password tidak dicetak; jumlah akun tidak dibatasi |

  - `BranchScopeTest`: data cabang kedua (dibuat hanya di test) tidak terlihat oleh akun `NS01`.
  - Lainnya: `PhoneNumberNormalizerTest`, `PrivateFileAccessTest` (guest/role salah ditolak),
    `AuditLogTest` (tidak memuat nilai rahasia), `ModuleDependencyTest`; seluruh test Fase 1.2
    tetap hijau (test halaman staf memakai akun dengan cabang valid).
- **Urutan implementasi:** (1) Migration A → B → C beserta test A1–A6 dan C1–C13;
  (2) `StaffBranchContext` + middleware cabang staf, `PublicBranchContext`, scope query cabang;
  (3) `nayla:staff-create` dengan test P1–P7; (4) test Fase 1.2 disesuaikan memakai akun dengan
  cabang valid. Semua langkah diuji di `nayla_service_test`; database development tidak disentuh.
- **Migration development:** hanya setelah persetujuan; urutan: pemeriksaan baca-saja sebelum
  migration (ADR-001 §7.2) → `migrate --pretend` → `migrate` → verifikasi setelah migration
  (ADR-001 §7.2). Migration A–C dijalankan bersamaan dengan rilis kode fondasi karena konteks staf
  menolak akun tanpa cabang.
- **Selesai bila:** semua test hijau; tidak ada perubahan tampilan; tidak ada UI cabang.

### 2.2 — Slice 1: Penerimaan Pesanan → Antrean Teknisi (rekomendasi slice pertama)
> **Diperbarui 16 November 2026:** Slice 1 dirinci ulang sebagai Fase 3.2 (sub-slice 3.2.0–3.2.8)
> di [PHASE-3.2-ORDERS-SPEC.md](PHASE-3.2-ORDERS-SPEC.md). Bila uraian di bawah berbeda (mis.
> `CustomerMatcher`, prioritas di penugasan, OD pemblokir), spesifikasi Fase 3.2 yang berlaku.

- **Alur end-to-end:** Admin mencatat perangkat yang datang → sistem mencocokkan/membuat profil
  pelanggan via WA ternormalisasi → nomor nota unik dibuat → foto penerimaan disimpan privat →
  akses perangkat disimpan terenkripsi → Admin menugaskan teknisi & prioritas → pesanan berstatus
  `baru_dicatat` dengan riwayat → pesanan tampil di Semua Pesanan, detail pesanan, dan Antrean
  Saya Teknisi.
- **Requirement:** FR-ADM-ORD-01..04, 06..09; FR-ADM-CUS-01, 08, 09; FR-TEK-ANT-01, 03..05
  (penugasan & prioritas); §7.1 (status awal + riwayat); §9.1 (nomor unik, satu penugasan aktif);
  §14.2.1/§16.12 (simpan terenkripsi, lihat tercatat); §14.2.4 (OD-12); §14.2.5 (histori
  penugasan); §14.2.6 (foto penerimaan wajib); §16.4 (Ditunggu/Ditinggal).
- **Tabel:** `customers`, `order_number_sequences`, `orders`, `order_photos`, `order_assignments`,
  `order_status_histories`, `service_categories`* (+ nama teknisi* bila OD-21).
  `orders.branch_id` wajib (dari resolver); `customers`/`order_number_sequences`/`service_categories`
  mengikuti OD-02/OD-03/OD-07; tabel turunan mewarisi lewat `order_id`.
- **Isolasi cabang:** test membuktikan pesanan cabang kedua (hanya di DB test) tidak muncul di
  daftar, detail, maupun antrean akun cabang pertama.
- **Service:** `OrderIntakeService` (transaksi), `OrderNumberGenerator` (`SELECT … FOR UPDATE`),
  `CustomerMatcher`, `AssignmentService`.
- **Halaman yang dihubungkan:** `admin/pesanan` (form & daftar), detail pesanan (baru, mengikuti
  desain yang ada), `teknisi/antrean` & `teknisi/dashboard` (card antrean/prioritas).
  Perubahan frontend wajib karena SRS: field kelengkapan, kondisi fisik, foto wajib, akses
  perangkat, mode servis; "Estimasi Selesai" → "Prioritas Tinggi" (FR-TEK-ANT-08).
- **Test:** AT-02 (`OrderNumberGeneratorTest`, termasuk simulasi bersamaan), AT-03
  (`CustomerMatchingTest`), AT-23 (`OrderIntakeTest`: tanpa foto ditolak), AT-21 (bila OD-12),
  AT-22 (`OrderAssignmentTest`), AT-04/AT-05 sesuai OD-22, `DeviceAccessSecretTest`
  (terenkripsi di DB, tidak muncul di log/HTML publik, akses tercatat), validasi input & kirim ganda.
- **Belum termasuk:** penghapusan akses perangkat (butuh serah terima → Slice 6).
- **Selesai bila:** Admin dapat membuat pesanan nyata dan Teknisi melihatnya di antrean, seluruh
  test hijau, dan data dummy di halaman terkait diganti data database.

### 2.3 — Slice 2: Konsultasi Publik → Konsultasi Admin
- **Requirement:** FR-PUB-02..06; FR-ADM-CON-01..03; §16.8; CONSULT-01; §9.3 (throttle form publik).
- **Tabel:** `consultations` (+ riwayat upaya kontak* sesuai OD-19).
- **Halaman:** form konsultasi beranda (sudah ada, tambah penyimpanan & throttle), `admin/konsultasi`
  (ganti localStorage dengan data DB).
- **Test:** AT-01, §16.16 #6–#7, throttle, foto privat hanya untuk staf.
- **Pemblokir:** OD-04, OD-10, OD-19.
- **Status 2 Des 2026: IMPLEMENTED, menunggu persetujuan.** OD-04 V1 (satu cabang aktif), OD-19
  (`KS-NS01-YYMM-0001` + riwayat kontak), OD-10(4) (1 foto privat), §9.3 (throttle 5/10 menit/IP +
  honeypot). Tabel `consultations`, `consultation_number_sequences`, `consultation_contact_attempts`.
  Test: `ConsultationFlowTest`. Catatan: aktivasi cabang kedua butuh pemilih cabang publik dulu (OD-04).

### 2.4 — Slice 3: Diagnosis bersama, review, penawaran, keputusan pelanggan
- **Dipecah (2 Des 2026):** **3A** diagnosis bersama + review Admin — **IMPLEMENTED, menunggu
  persetujuan** (OD-13, OD-23 FINAL); **3B** penawaran + keputusan pelanggan — **IMPLEMENTED, menunggu
  persetujuan**: penawaran dari diagnosis Disetujui (harga boleh diubah), kirim via WhatsApp →
  Menunggu Persetujuan; Admin mencatat Setuju → Dalam Perbaikan / Tolak (alasan wajib) → Dibatalkan;
  harga berubah → versi baru; tanpa biaya cek saat ditolak (diatur Slice 6).
- **Requirement:** §6.3, §6.4, §7.2, §16.5–§16.7, FR-ADM-STS-02..05, 07; FR-TEK-DSH-10/11;
  FR-TEK-ANT-06/07/09/11; FR-PUB-11; APPROVAL-01.
- **Tabel:** `diagnoses`, `diagnosis_versions`, `diagnosis_part_needs`, `quotes`, `quote_decisions`.
- **Test:** AT-06..10, AT-12 (bagian keputusan), AT-16, AT-20, §16.16 #1–#4.
- **Pemblokir:** OD-13, OD-23, OD-26 (+ OD-10 foto diagnosis).

### 2.5 — Slice 4: Transisi status, publikasi, tracking pelanggan
- **IMPLEMENTED, menunggu persetujuan (2 Des 2026):** `order_publications` (Admin klik Publikasikan +
  catatan publik; pelanggan hanya melihat yang dipublikasikan), cek status nomor nota + 4 digit WA
  (OD-32 CR), data minimal, total penawaran terakhir, nama + alamat toko (OD-05), tombol setuju/tolak
  dihapus (OD-33), throttle 10/menit/IP. Transisi `dalam_perbaikan → siap_diambil` dkk tetap Slice 5/6.
- **Requirement:** §7.1, §7.3, FR-ADM-STS-01, 06, 08; FR-PUB-07..09; §9.1 (StatusTransitionService).
- **Tabel:** `order_publications` (+ penggunaan `order_status_histories`).
- **Test:** `StatusTransitionTest` (transisi sah/tidak sah), AT-08, AT-10, AT-24 (foto tidak publik),
  throttle tracking.
- **Pemblokir:** OD-05, OD-32, OD-33.

### 2.6 — Slice 5: Inventori, pembelian, perbaikan & pemakaian sparepart
- **Inventori Dasar dimajukan (2 Des 2026)** sebelum Slice 3 agar diagnosis memilih sparepart asli
  (keputusan 1c): katalog global, kategori awal, model HP, stok per cabang (stok awal + penyesuaian,
  ledger append-only, anti klik ganda), lihat stok semua cabang (baca saja). **IMPLEMENTED, menunggu
  persetujuan.** Sisa Slice 5: pembelian/harga modal, pemakaian, retur, stok rusak (OD-17), transfer.
- **Slice 5A IMPLEMENTED, menunggu persetujuan (2 Des 2026; keputusan 1a 2b 3a):** modul Purchases —
  master supplier global (OD-16), pembelian banyak baris per cabang (append-only, idempoten, kunci saldo
  urut), harga modal terkini per cabang = pembelian terakhir + snapshot `unit_cost` di mutasi (AT-27/36),
  stok rusak terpisah (OD-17). Teknisi tidak bisa membuka pembelian/supplier (AT-31).
- **Slice 5B IMPLEMENTED, menunggu persetujuan (2 Des 2026; 4a 5a 6a + 1a 2a 3a 4a):** pemakaian sparepart per pesanan, pengembalian merujuk
  mutasi awal (Admin; ke tersedia/rusak), teknisi klik Perbaikan Selesai → Admin ubah Siap Diambil,
  kerusakan tambahan → penawaran revisi.
- **Requirement:** FR-ADM-INV-01..11; §14.4; §16.9 (pembelian, pemakaian); §16.6 (kerusakan tambahan);
  FR-TEK-ANT-10; FR-TEK-DSH-03/08.
- **Tabel:** `spare_parts`, `spare_part_categories`*, `device_models`, `spare_part_device_model`,
  `stock_movements`, `purchases`*, `purchase_items`*.
- **Test:** AT-13, AT-26..34, AT-36, §16.16 #10–#12, concurrency stok.
- **Pemblokir:** OD-06, OD-07, OD-15, OD-16, OD-17, OD-29.

### 2.7 — Slice 6: Pembayaran, serah terima, pembatalan, penghapusan akses perangkat
- **IMPLEMENTED, menunggu persetujuan (2 Des 2026; keputusan 1a 2a 3a 4a 5a):** modul Payments —
  ledger `payments` append-only (pembayaran/refund terpisah, metode Tunai/Transfer/QRIS, `paid_at`
  boleh mundur), status bayar turunan (Belum/DP/DP-Sebagian/Lunas) dari total penawaran berlaku;
  serah terima hanya bila lunas → Selesai otomatis + nilai akses dihapus; pesanan batal → catat
  pengembalian HP + pengingat refund; batal saat Dalam Perbaikan dengan biaya tetap ditagih (tanpa
  rumus); ringkasan bayar & sisa di cek status pelanggan. Nominal rupiah bulat (konsisten `quotes`).
- **Requirement:** §9.2; FR-ADM-STS-09..12; FR-PUB-12; §14.3.6; §16.10; §16.12 (hapus setelah
  serah terima/pengembalian).
- **Tabel:** `payments`, `device_handovers`.
- **Test:** AT-12, AT-14, AT-15, §16.16 #14–#15, idempotency pembayaran.

### 2.8 — Slice 7: Retur supplier, garansi & klaim
- **7A IMPLEMENTED, menunggu persetujuan (2 Des 2026; keputusan 1b 2a):** retur ke supplier di
  modul Purchases — kirim dari stok rusak atau stok tersedia (barang keluar dari saldo asal),
  jawaban supplier dipecah per jumlah: tukar (stok tersedia +), potong nota / uang kembali (nominal),
  ditolak (kembali ke saldo asal, alasan wajib). Append-only, idempoten, diaudit.
- **7B IMPLEMENTED, menunggu persetujuan (2 Des 2026):** modul Warranties — garansi tersimpan per item saat
  serah terima (event DeviceHandedOver), klaim lewat form penerimaan (event OrderReceived), keputusan
  valid = penawaran Rp 0 otomatis disetujui. Default garansi kategori diatur di Master Sparepart.
- **7B keputusan (2 Des 2026; 3a 4a 5a):** garansi default per kategori sparepart + dropdown per item
  (Tanpa/7/14/30/60/90 hari) + garansi jasa; klaim = pesanan baru bertanda GARANSI tertaut nota asal,
  tagihan Rp 0, stok/modal tetap dicatat; "Klaim ke-N" per item, default 1x, klaim berikutnya wajib
  alasan pengecualian Admin; klaim tidak memperpanjang masa garansi; klaim tidak valid → lanjut servis
  berbayar atau batal. OD-09: klaim hanya di cabang nota asal (V1).
- **Requirement:** §16.9 (retur), §14.3.1–§14.3.5, §16.11.
- **Tabel:** `supplier_returns`*, garansi item*, klaim garansi*.
- **Test:** AT-25, §16.16 #13.
- **Pemblokir:** OD-16, OD-17, OD-18.

### 2.9 — Slice 8: Dashboard, pelanggan, laporan, tahunan, ekspor
- **Requirement:** FR-ADM-DSH-01..07; FR-ADM-CUS-02..07; FR-ADM-REP-01..07; §14.2.3; §15; §16.13;
  FR-TEK-DSH-02/05/06/07 (card dan grafik teknisi dari data).
- **Test:** AT-17, AT-35, AT-37, AT-38, §16.16 #16.
- **Keputusan (2 Des 2026):** OD-11 = tanggal pesanan Selesai; OD-25 = CSV + halaman cetak, tanpa package;
  tampilan dummy diganti halaman server-rendered; dipecah 8A/8B.
- **8A (selesai):** dashboard Admin (periode, 6 kartu event/snapshot, pemasukan kas bruto/refund/bersih,
  Pesanan Terbaru), statistik & filter pelanggan, kartu + grafik mingguan Teknisi.
- **8B (selesai):** laporan keuangan (kas, laba kotor per pesanan Selesai, transaksi berhasil, grafik +
  banding periode), laporan tahunan vs tahun lalu, inventori ringkas, ekspor CSV + halaman cetak.

### 2.9b — Paket aktivasi cabang (Slice 9)
- **Keputusan (2 Des 2026):** 1a pilih toko di form konsultasi; 2a harga modal ikut transfer; 3a klaim
  garansi lintas cabang; 4a aktivasi via artisan, role Owner = slice terpisah (sebelum/bersama hardening).
- **9A (selesai):** transfer stok kirim → terima / batal, form "Bagi stok" banyak tujuan, audit.
- **9B (selesai):** pilihan toko publik (OD-04), klaim garansi lintas cabang (OD-09),
  `nayla:branch-activate NSdd [--deactivate]` dengan syarat (alamat, Admin aktif, tanpa pesanan berjalan /
  transfer dalam perjalanan).
- **Langkah aktivasi NS02/NS03:** `nayla:branch-address` → `nayla:staff-create` (Admin, + Teknisi) →
  `nayla:branch-activate`.
- **10A (selesai):** role Owner — `/owner` ringkasan semua cabang (gabungan + per cabang, ekspor CSV),
  Audit Log semua cabang; baca lewat `OwnerBranchContext` (scope cabang tetap, tulis ditolak);
  `nayla:staff-create --role=owner` (tanpa cabang).
- **10B (selesai):** Owner kelola akun toko (buat / reset password: password sementara tampil sekali,
  wajib diganti saat login; nonaktifkan dengan proteksi Admin terakhir), halaman Cabang (alamat +
  aktif/nonaktif lewat `BranchActivation`, aturan sama dengan artisan), ganti password sendiri.
  Tanpa pindah cabang (akun dipakai bersama per toko, keputusan 4b).

### 2.10 — Hardening
- Uji role isolation, versi penawaran, pencegahan duplikat, stok, pembayaran, snapshot historis
  (§12 Tahap 7); uji transaksi bersamaan; audit keamanan §16.15; prosedur backup/restore §16.14
  (OD-27); OD-24 session driver.
- **11A (selesai, 3 Des 2026; keputusan 1b 2a 3a 4a 5a):** 2FA TOTP wajib untuk Owner
  (`pragmarx/google2fa` + `bacon/bacon-qr-code`, QR scan; kode anti-replay; 8 kode cadangan sekali pakai
  disimpan sebagai HMAC terenkripsi, tampil sekali; `nayla:two-factor-reset` untuk HP hilang);
  `SESSION_DRIVER=database`; header keamanan dasar (`SecurityHeaders`). CSP ketat = follow-up.
- **11B (selesai, 3 Des 2026; keputusan 1a 2a 3a 4a):** `laravel/framework` 12.75 + symfony 7.4.25
  (composer audit bersih); uji transaksi bersamaan sungguhan (2 proses PHP: nomor nota, stok terakhir,
  stok pertama, pelunasan, terima transfer) — menemukan & memperbaiki: pembayaran/retur supplier/versi
  penawaran membaca snapshot lama (kunci kini lebih dulu + baca terkunci), deadlock nomor pertama periode
  (nota, konsultasi) dan saldo stok pertama (kunci baris induk dulu); `nayla:backup` / `nayla:backup-restore`
  / `nayla:backup-key` (lihat BACKUP-RESTORE.md).
- **CSP (selesai, 3 Des 2026; keputusan 1a 2a 3a 4a):** `Content-Security-Policy` ketat untuk script
  (`'self'` + nonce per request lewat `<script @nonce>`, tanpa `unsafe-inline`/`unsafe-eval`); lucide
  0.468.0 di-host sendiri (`public/vendor/lucide`); 15 handler `onclick/onsubmit` diganti `data-confirm` /
  `data-print` / `data-reload-after` (`resources/js/csp-actions.js`); style inline tetap diizinkan;
  `form-action` mengizinkan wa.me. Dijaga `CspArchitectureTest` + `ContentSecurityPolicyTest`.

---

## 4. Definition of Done per slice

1. Migration hanya menambah (tidak mengubah migration lama), reversible, didaftarkan di
   `ModuleDependencyTest::TABLE_OWNERS`.
2. Aturan bisnis di Service/Action dengan database transaction; Form Request untuk validasi;
   Policy untuk otorisasi data.
3. Halaman Blade terkait memakai data database; desain dipertahankan; localStorage/dummy terkait dihapus.
4. Test untuk alur normal, input tidak valid, hak akses salah, kirim ganda, dan (bila relevan)
   transaksi bersamaan; seluruh suite hijau di `nayla_service_test`.
5. Matriks requirement diperbarui (kolom Backend/Database/Test/Status).
6. Review & persetujuan pemilik proyek sebelum slice berikutnya; migration development hanya
   setelah persetujuan.

---

## 5. Rekomendasi vertical slice pertama

**Slice 1 — Penerimaan Pesanan → Antrean Teknisi** (setelah fondasi 2.1).

Alasan (berdasarkan SRS, bukan kemudahan coding):
- **Dependensi:** Orders adalah pusat transaksi (§8) dan dibutuhkan oleh Diagnosis, Tracking,
  Repairs, Inventory (pemakaian), Payments, Warranties, dan Reports. Tanpa pesanan nyata, tidak ada
  slice hilir yang bisa diuji end-to-end.
- **Prioritas SRS:** §12 Tahap 2 "Master dan penerimaan" adalah tahap implementasi pertama setelah
  fondasi; alur bisnis §3 dimulai dari pencatatan perangkat di toko (langkah 3–5).
- **Kebutuhan operasional toko:** menggantikan pencatatan ganda nota fisik vs website (§1.3) dan
  menghasilkan nomor nota unik yang ditulis di nota kertas (DEC-01) — nilai langsung sejak hari pertama.
- **Risiko teknis tinggi yang perlu diselesaikan lebih awal:** nomor nota anti-duplikat dengan row
  lock (AT-02), enkripsi akses perangkat (§16.12), file privat, dan penerapan pertama `branch_id`
  + scope cabang (OD-01 FINAL) pada tabel transaksi — semuanya menentukan pola yang akan diikuti
  modul lain.
- **Dapat diuji end-to-end:** Admin membuat pesanan → nomor nota → detail → Teknisi melihat di Antrean
  Saya; mencakup AT-02, AT-03, AT-22, AT-23 (dan AT-21, AT-04/05 sesuai keputusan).

**Alternatif bila keputusan Slice 1 belum siap:** Slice 2 (Konsultasi) dapat dikerjakan lebih dulu
karena berdiri sendiri (FR-PUB-06) dan hanya membutuhkan OD-04, OD-10 (foto konsultasi), dan OD-19.
Namun slice ini tidak membuka slice hilir lain.
