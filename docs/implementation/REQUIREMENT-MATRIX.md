# Requirement Traceability Matrix — Nayla Service

- **Sumber requirement:** `SRS_Nayla_Service_v0.6_Konsolidasi_Final.docx` (13 November 2026).
  Teks diekstrak ulang dari file `.docx` pada 14 November 2026 dan diverifikasi identik.
- **Pelengkap:** `docs/architecture/ADR-001-multi-cabang.md` (change request multi-cabang),
  `docs/implementation/PHASE-3.2-ORDERS-SPEC.md` (keputusan & scope change Fase 3.2), dan
  keputusan pemilik proyek Fase 0 s.d. 16 November 2026.
- **Kondisi kode yang diaudit:** branch `refactor/modular-monolith`, dasar commit `08ce48b`
  (Fase 1.2), diperbarui per commit `dbfab56` (fondasi cabang Fase 2.1, Customers Fase 3.1) dan
  Fase 3.2.1 (normalisasi nomor WhatsApp pelanggan), serta Fase 3.2.2 (kategori layanan; implemented,
  menunggu persetujuan final dan commit).
- **Aturan:** ID dan istilah mengikuti SRS. Bagian SRS yang tidak memiliki ID ditulis sebagai
  nomor bagian (mis. `§6.3.4`). Tidak ada requirement baru yang dikarang; hal yang belum jelas
  dirujuk ke `OPEN-DECISIONS.md` (kode `OD-xx`).

Dokumen terkait: [MODULE-MAP.md](MODULE-MAP.md) · [PHASE-2-ROADMAP.md](PHASE-2-ROADMAP.md) ·
[OPEN-DECISIONS.md](OPEN-DECISIONS.md) · [PHASE-3.2-ORDERS-SPEC.md](PHASE-3.2-ORDERS-SPEC.md)

> **Pembaruan 16 November 2026:** baris requirement penerimaan pesanan diperbarui pada baris ID yang
> sama (tidak ada baris baru). Status `SPESIFIKASI 3.2.x` berarti keputusan FINAL dan spesifikasi
> sudah ditulis, **belum ada kode atau test**. Keputusan OPEN yang tersisa disebut di kolom Status.
> Traceability lengkap (SRS → keputusan → AC → slice) dan daftar scope change (CR-3.2-x):
> PHASE-3.2-ORDERS-SPEC.md §7.

---

## 0. Legenda

| Kolom | Nilai |
|---|---|
| **Frontend** | `Ada` = terhubung ke backend nyata · `Dummy` = halaman ada, data hardcoded/JS/localStorage · `Dummy*` = dummy dan isinya belum sesuai SRS · `Belum` = belum ada halaman/elemen · `—` = tidak perlu UI |
| **Backend** | `Ada` · `Parsial` · `Belum` · `—` |
| **Database** | Nama tabel rencana (baseline 22 tabel SRS §8 + kebutuhan v0.6). `*` = nama/struktur belum final |
| **Test** | ID kriteria penerimaan SRS (`AT-xx`, `§16.16 #n`) dan file test yang ada / direncanakan |
| **Status** | `SELESAI` · `STATIS` (berfungsi tanpa data dinamis) · `FRONTEND SAJA` · `BELUM` · `DIGANTIKAN v0.6` · `TERBLOKIR OD-xx` (butuh keputusan sebelum implementasi) · `IMPLEMENTED 3.2.x` (kode + test sub-slice 3.2.x lulus dan di-commit) · `SPESIFIKASI 3.2.x` (keputusan FINAL dan spesifikasi sub-slice 3.2.x sudah ditulis di PHASE-3.2-ORDERS-SPEC.md; **kode belum diimplementasikan**, test belum ada) |

Ringkasan kondisi saat ini: backend nyata ada untuk Authentication & Authorization (Fase 1.2),
fondasi cabang (Fase 2.1), profil pelanggan global (Fase 3.1), dan normalisasi nomor WhatsApp
pelanggan + konfirmasi nomor bersama (Fase 3.2.1). Halaman Admin lain, Teknisi,
dan tracking pelanggan masih memakai data dummy; form konsultasi publik memvalidasi input tetapi
tidak menyimpan. Orders Fase 3.2: kategori layanan (3.2.2) sudah diimplementasikan, menunggu
persetujuan final dan commit; 3.2.3–3.2.8 baru berupa spesifikasi.

---

## 1. Aktor (SRS §1.2, §16.3, keputusan V1)

| Aktor | Login | Ketentuan V1 | Status |
|---|---|---|---|
| Pelanggan | Tidak | Melihat company profile, mengirim konsultasi, tracking dengan nomor nota. Tidak dibuatkan akun; profil `customers` berbeda dari `users`. | Halaman publik ada (statis/dummy) |
| Admin | Ya | V1: satu akun Admin (SRS mengizinkan beberapa akun; sistem tidak membatasi jumlah). Pemilik memakai akses Admin (DEC-15). | Login & proteksi SELESAI |
| Teknisi | Ya | V1: satu akun Teknisi (§16.3 akun bersama). Nama teknisi opsional (§16.3) — OD-21. | Login & proteksi SELESAI |
| Owner | — | Tidak ada pada V1 (DEC-15, §16.3). Rencana masa depan (ADR-001). | Tidak diimplementasikan (sesuai keputusan) |

---

## 2. Pelanggan Publik (SRS §4)

| Requirement ID | Fitur | Aktor | Modul | Frontend | Backend | Database | Test | Status |
|---|---|---|---|---|---|---|---|---|
| FR-PUB-01 | Company profile & informasi layanan | Pelanggan | Publik (OD-20) | Ada (statis) | Ada (route + view statis) | — | `RouteRegressionTest` (ada) | STATIS |
| FR-PUB-02 | Form konsultasi: nama, WA, model HP, deskripsi, foto opsional | Pelanggan | Consultations | Ada | Parsial — validasi `StoreConsultationRequest` (WA: G3 lewat `App\Support\WhatsApp\WhatsAppNumber` — hanya nomor HP Indonesia `08`/`62`/`+62` diikuti `8`, batas panjang G3a OPEN; foto jpg/jpeg/png ≤5 MB, persetujuan); belum disimpan | `consultations` | `RouteRegressionTest`, `PublicConsultationWhatsAppTest` (ada); rencana `ConsultationSubmissionTest` | IMPLEMENTED (Slice 2, `ConsultationFlowTest`) |
| FR-PUB-03 | Simpan ke `consultations` + konfirmasi | Pelanggan | Consultations | Ada (halaman sukses) | Belum — POST tidak menyimpan | `consultations` | AT-01 | IMPLEMENTED (Slice 2, `ConsultationFlowTest`) |
| FR-PUB-04 | Admin melihat data persis sesuai kiriman, termasuk foto & waktu | Admin | Consultations | Dummy (localStorage) | Belum | `consultations` + file privat | AT-01 | IMPLEMENTED (Slice 2, `ConsultationFlowTest`) |
| FR-PUB-05 | Admin menghubungi via WhatsApp di luar sistem | Admin | Consultations | Dummy | Belum | — | §16.16 #6 | IMPLEMENTED (Slice 2, `ConsultationFlowTest`) |
| FR-PUB-06 | Konsultasi tidak otomatis menjadi pelanggan/pesanan | Sistem | Consultations | — | Belum | — | AT-01 | IMPLEMENTED (Slice 2, `ConsultationFlowTest`) |
| FR-PUB-07 | Tracking dengan nomor nota tanpa login (+ 4 digit WA, CR OD-32) | Pelanggan | Tracking | Implemented | Slice 4 | `orders`, `order_publications` | `PublicTrackingTest` | IMPLEMENTED |
| FR-PUB-08 | Tracking hanya menampilkan yang sudah dipublikasikan | Pelanggan | Tracking | Implemented | Slice 4 | `order_publications` | AT-08 (`PublicTrackingTest`) | IMPLEMENTED |
| FR-PUB-09 | Pelanggan hanya melihat total penawaran; modal/biaya internal/kredensial tersembunyi | Pelanggan | Tracking, Diagnosis | Implemented | Slice 4 | `quotes` | AT-10 (`PublicTrackingTest`) | IMPLEMENTED |
| FR-PUB-10 | Persetujuan via token unik | Pelanggan | — | Dummy (tombol setuju/tolak masih ada — OD-33) | — | ~~`quote_approval_tokens`~~ | ~~AT-11~~ | DIGANTIKAN v0.6 (§16.5, APPROVAL-01) |
| FR-PUB-11 | Diam/tidak merespons bukan persetujuan | Sistem | Diagnosis | — | Belum | `quote_decisions` | §16.5 | BELUM |
| FR-PUB-12 | Penolakan membatalkan pesanan; pengembalian perangkat dicatat terpisah | Admin | Diagnosis, Orders, Payments | Implemented | Slice 6 | `quote_decisions`, `device_handovers` | AT-12 (`PaymentFlowTest`) | IMPLEMENTED |

## 3. Admin — Dashboard (SRS §5.1)

| Requirement ID | Fitur | Aktor | Modul | Frontend | Backend | Database | Test | Status |
|---|---|---|---|---|---|---|---|---|
| FR-ADM-DSH-01 | Filter periode: Hari Ini, Kemarin, 7/30 Hari, Tahun Ini, Rentang | Admin | Reports | Implemented | Slice 8A | — | `AdminDashboardTest` | IMPLEMENTED (Slice 8A) — preset + rentang, hari kalender Asia/Jakarta; `ReportPeriod` |
| FR-ADM-DSH-02 | Enam card status | Admin | Reports | Implemented | Slice 8A | `orders`, `order_status_histories` | `AdminDashboardTest` | IMPLEMENTED (Slice 8A) — Pesanan Masuk, Selesai, Dalam Pemeriksaan, Menunggu Persetujuan, Dalam Perbaikan, Siap Diambil |
| FR-ADM-DSH-03 | Event vs snapshot akhir periode | Admin | Reports | Implemented | Slice 8A | `order_status_histories` | `AdminDashboardTest` (AT-17) | IMPLEMENTED (Slice 8A) — Masuk/Selesai = kejadian; 4 status proses = snapshot riwayat pada akhir periode |
| FR-ADM-DSH-04 | Pemasukan terverifikasi (pembayaran − refund per tanggal kejadian) | Admin | Reports | Implemented | Slice 8A | `payments` | `AdminDashboardTest` (AT-38) | IMPLEMENTED (Slice 8A) — bruto, refund, bersih per `paid_at` |
| FR-ADM-DSH-05 | Tabel Pesanan Terbaru | Admin | Reports | Implemented | Slice 8A | `orders`, `customers`, `payments` | `AdminDashboardTest` | IMPLEMENTED (Slice 8A) — status bayar dari `Billing::summaries` (batch) |
| FR-ADM-DSH-06 | Pencarian tabel terpisah dari filter periode | Admin | Reports | Implemented | Slice 8A | — | `AdminDashboardTest` | IMPLEMENTED (Slice 8A) — cari/status tabel terpisah dari periode, keduanya saling dibawa di URL |
| FR-ADM-DSH-07 | Biaya belum ditetapkan = "Belum Ditentukan", bukan Rp0 | Admin | Reports | Implemented | Slice 8A | `quotes` | `AdminDashboardTest` | IMPLEMENTED (Slice 8A) |

## 4. Admin — Pesanan (SRS §5.2)

| Requirement ID | Fitur | Aktor | Modul | Frontend | Backend | Database | Test | Status |
|---|---|---|---|---|---|---|---|---|
| FR-ADM-ORD-01 | Admin mencatat pesanan perangkat yang datang ke toko | Admin | Orders | Dummy* (modal 5 field) | Belum | `orders` | rencana `OrderIntakeTest` | SPESIFIKASI 3.2.4 — AC-09; PHASE-3.2-ORDERS-SPEC.md §2.1 |
| FR-ADM-ORD-02 | Form: identitas, perangkat, layanan awal, keluhan, kelengkapan, kondisi fisik, **foto penerimaan wajib** | Admin | Orders | Dummy* (kelengkapan, kondisi, foto wajib belum ada) | Belum | `orders`, `order_photos` | AT-23 | SPESIFIKASI 3.2.4 — D2, D6/D12; G6 OPEN; AC-03, AC-21 |
| FR-ADM-ORD-03 | Akses perangkat: tidak perlu / dibuka pelanggan / PIN / password / pola + persetujuan; masked + ikon mata; pola digambar | Admin | Orders | Belum | Belum | `order_device_accesses`* (usulan TS-2, terenkripsi) | §16.16 #15 | SPESIFIKASI 3.2.3–3.2.7 — G1 FINAL (terenkripsi pada pesanan, dihapus saat `selesai`/`dibatalkan`; dilihat hanya Admin cabang pesanan dan akun Teknisi dengan penugasan aktif pada pesanan itu, D5/AR-4); G1a, G1b, TS-1..3 OPEN; AC-08, AC-50..53, AC-57 |
| FR-ADM-ORD-04 | Nomor nota otomatis & unik (contoh `NS-YYMM-0001`) | Sistem | Orders | Dummy* (format `NS-241048`) | Belum | `order_number_sequences` | AT-02 | SPESIFIKASI 3.2.3 — D1/G13 `NS01-YYMM-0001` (CR-3.2-1); G2 OPEN; AC-01, AC-02, AC-54 |
| FR-ADM-ORD-05 | Nomor ditulis ulang di nota fisik; cetak nota → V2 | Admin | — | — | — | — | — | DI LUAR SISTEM (V1) |
| FR-ADM-ORD-06 | Semua Pesanan: cari Order ID/nama/WA/model; filter status, pembayaran, tanggal, merek, urutan | Admin | Orders | Dummy* (filter merek & urutan belum ada) | Belum | `orders` | rencana | SPESIFIKASI 3.2.5 — H1 (cabang sendiri); filter pembayaran menunggu Slice 6 |
| FR-ADM-ORD-07 | Detail pesanan lengkap (penerimaan s.d. serah terima) | Admin | Orders | Belum (halaman detail tidak ada) | Belum | semua tabel order | rencana | SPESIFIKASI 3.2.5 — bagian penerimaan, foto, riwayat, koreksi (G12); bagian lain di slice terkait |
| FR-ADM-ORD-08 | Pencocokan pelanggan lama via WA ternormalisasi; ambigu → konfirmasi Admin | Admin | Customers, Orders | Parsial (halaman Pelanggan: peringatan + konfirmasi; form pesanan belum) | Parsial (normalisasi + `CustomersByPhone` ada; form pesanan belum) | `customers`, `orders` | AT-03; `CustomerWhatsAppNumberTest`, `WhatsAppNumberTest`, `NormalizeCustomerPhonesMigrationTest` | IMPLEMENTED 3.2.1 — normalisasi `+62` D9, G3 (hanya nomor HP Indonesia), H3/H3a di halaman Pelanggan (CR-3.2-3); AC-05, AC-29 (bagian Pelanggan), AC-45 · SPESIFIKASI 3.2.4 — pencocokan di form pesanan (N1–N4; AC-06, AC-29 bagian form pesanan, AC-36); G3a OPEN |
| FR-ADM-ORD-09 | Layanan saat penerimaan = kebutuhan awal; diagnosis bisa berbeda | Sistem | Orders, Diagnosis | — | Belum | `orders`, `diagnosis_versions` | rencana | SPESIFIKASI 3.2.4 — D12 (kebutuhan awal teks wajib, CR-3.2-5); AC-21. **Diubah CR-UJI-1 (10 Des 2026):** kebutuhan awal dihapus, cukup Keluhan |

## 5. Admin — Konsultasi (SRS §5.3, §16.8)

| Requirement ID | Fitur | Aktor | Modul | Frontend | Backend | Database | Test | Status |
|---|---|---|---|---|---|---|---|---|
| FR-ADM-CON-01 | Menu Konsultasi menampilkan daftar dari website | Admin | Consultations | Dummy (localStorage) | Belum | `consultations` | AT-01 | IMPLEMENTED (Slice 2, `ConsultationFlowTest`) |
| FR-ADM-CON-02 | Detail: nama, WA, model, deskripsi, foto, waktu kirim | Admin | Consultations | Dummy | Belum | `consultations` | AT-01 | IMPLEMENTED (Slice 2, `ConsultationFlowTest`) |
| FR-ADM-CON-03 | Kontak manual via WhatsApp | Admin | Consultations | Dummy | Belum | — | §16.16 #6 | IMPLEMENTED (Slice 2, `ConsultationFlowTest`) |
| FR-ADM-CON-04 | Tidak wajib live chat/balasan di website | — | — | — | — | — | — | TIDAK PERLU (V1) |
| §16.8 | Kartu Konsultasi Masuk / Belum Dihubungi / Sudah Dihubungi; daftar (kode, nama, WA, perangkat, ringkasan, tanggal, status, aksi); cari & filter | Admin | Consultations | Dummy | Belum | `consultations` (+status) | §16.16 #7 | IMPLEMENTED (Slice 2) |
| §16.8 (CONSULT-01) | Klik "Hubungi via WhatsApp" → status Sudah Dihubungi, catat waktu & Admin, buka WA; klik ulang tidak mengembalikan status | Admin | Consultations | Dummy (localStorage) | Belum | `consultations`* + riwayat upaya kontak* | §16.16 #6 | IMPLEMENTED (Slice 2) |
| §16.8 | Nomor WA di Konsultasi/Pesanan/Update Status/Pelanggan dapat menjadi tautan WA | Admin | Support (helper) | Parsial | Belum | — | rencana | BELUM |
| §16.8 | Ikon tambah foto di desain tidak diasumsikan sebagai fitur unggah Admin | — | — | — | — | — | — | JANGAN DIIMPLEMENTASIKAN tanpa keputusan |

## 6. Admin — Update Status, Review Diagnosis, Tracking (SRS §5.4)

| Requirement ID | Fitur | Aktor | Modul | Frontend | Backend | Database | Test | Status |
|---|---|---|---|---|---|---|---|---|
| FR-ADM-STS-01 | Pilih pesanan & lihat progres dari database | Admin | Orders | Dummy | Belum | `orders`, `order_status_histories` | rencana | BELUM |
| FR-ADM-STS-02 | Diagnosis teknisi tampil dari sumber yang sama | Admin | Diagnosis | Dummy (localStorage) | Belum | `diagnoses`, `diagnosis_versions` | AT-07 | BELUM |
| FR-ADM-STS-03 | Review: terima / minta revisi dengan catatan | Admin | Diagnosis | Dummy | Belum | `diagnosis_versions` | AT-09 | BELUM |
| FR-ADM-STS-04 | Admin dapat mengisi/memperbarui diagnosis yang sama; versi & pelaku tercatat | Admin | Diagnosis | Dummy | Belum | `diagnosis_versions` | §16.16 #1 | BELUM (lihat OD-23) |
| FR-ADM-STS-05 | Harga penawaran final pada `quotes.total_price`, fleksibel | Admin | Diagnosis | Dummy | Belum | `quotes` | AT-10 | BELUM |
| FR-ADM-STS-06 | Publikasi diagnosis & penawaran; draft tidak tampil publik | Admin | Tracking | Dummy | Belum | `order_publications` | AT-08 | BELUM |
| FR-ADM-STS-07 | Revisi harga/lingkup setelah disetujui → versi baru + persetujuan ulang | Admin | Diagnosis | Belum | Belum | `quotes`, `quote_decisions` | §16.5, §16.6 | BELUM |
| FR-ADM-STS-08 | Transisi status hanya yang sah & tercatat | Admin | Orders | Dummy | Belum | `order_status_histories` | rencana `StatusTransitionTest` | SPESIFIKASI 3.2.6 — transisi awal (§2.2 spesifikasi); sisanya Slice 3–6; AC-10, AC-11 |
| FR-ADM-STS-09 | Penolakan → Dibatalkan; alasan & pengembalian dicatat | Admin | Orders, Diagnosis, Payments | Implemented | Slice 3B, 6 | `orders`, `device_handovers` | AT-12 (`PaymentFlowTest`) | IMPLEMENTED |
| FR-ADM-STS-10 | Siap Diambil ≠ Selesai; pembayaran bisa belum/DP/lunas | Admin | Orders, Payments | Implemented | Slice 6 | `orders`, `payments` | AT-15 (`PaymentFlowTest`) | IMPLEMENTED |
| FR-ADM-STS-11 | Selesai hanya jika pembayaran bersih lunas + perangkat diserahkan | Sistem | Payments → Orders | Implemented | Slice 6 | `payments`, `device_handovers` | AT-15 (`PaymentFlowTest`) | IMPLEMENTED |
| FR-ADM-STS-12 | Serah terima: waktu, petugas, penerima, kondisi/kelengkapan | Admin | Payments → Orders | Implemented | Slice 6 | `device_handovers` | `PaymentFlowTest` | IMPLEMENTED |
| FR-ADM-STS-13 | Perubahan website ≠ WhatsApp terkirim; WA manual | — | — | — | — | — | — | ATURAN (tanpa fitur) |

## 7. Admin — Database Pelanggan (SRS §5.5)

| Requirement ID | Fitur | Aktor | Modul | Frontend | Backend | Database | Test | Status |
|---|---|---|---|---|---|---|---|---|
| FR-ADM-CUS-01 | Satu profil → banyak pesanan | Sistem | Customers | — | Parsial (profil 3.1) | `customers`, `orders` | rencana | SELESAI sebagian — profil global (Fase 3.1); relasi ke pesanan: SPESIFIKASI 3.2.3 |
| FR-ADM-CUS-02 | Total Pelanggan = pelanggan unik | Admin | Customers | Implemented | Slice 8A | `customers` | `CustomerStatsTest` | IMPLEMENTED (Slice 8A) — profil unik global |
| FR-ADM-CUS-03 | Pelanggan Aktif = punya ≥1 pesanan belum tuntas | Admin | Customers | Implemented | Slice 8A | `orders` | `CustomerStatsTest` | IMPLEMENTED (Slice 8A) — pesanan belum Selesai/Dibatalkan di cabang login |
| FR-ADM-CUS-04 | Repeat Order = ≥2 pesanan Selesai; batal tidak dihitung | Admin | Customers | Implemented | Slice 8A | `orders` | `CustomerStatsTest` | IMPLEMENTED (Slice 8A) — ≥2 Selesai di cabang login |
| FR-ADM-CUS-05 | Filter Semua/Aktif/Repeat/Tidak Aktif | Admin | Customers | Implemented | Slice 8A | — | `CustomerStatsTest` | IMPLEMENTED (Slice 8A) — kartu statistik = filter (`?segmen=`) |
| FR-ADM-CUS-06 | Daftar: nama, WA, perangkat terakhir, total bayar bersih, status terbaru | Admin | Customers | Implemented | Slice 8A | `customers`, `orders`, `payments` | `CustomerStatsTest` | IMPLEMENTED (Slice 8A) — kontrak `Customers\Contracts\CustomerInsights`, implementasi Reports |
| FR-ADM-CUS-07 | Detail pelanggan + riwayat servis + total pembayaran | Admin | Customers, Orders | Implemented | Slice 8A | idem | `CustomerStatsTest` | IMPLEMENTED (Slice 8A) — detail: perangkat & status terakhir, total bayar bersih cabang ini |
| FR-ADM-CUS-08 | Cocokkan via WA ternormalisasi; tidak dipaksa unique | Sistem | Customers | — | Ada (index bukan unique; normalisasi `+62`; `CustomersByPhone`) | `customers` (index, bukan unique) | AT-03; `CustomerWhatsAppNumberTest`, `WhatsAppNumberTest`, `NormalizeCustomerPhonesMigrationTest` | IMPLEMENTED 3.2.1 — index bukan unique (3.1); normalisasi `+62` D9, G3 FINAL (hanya nomor HP Indonesia) (CR-3.2-3); migration data `+62`; AC-05, AC-36 (query kandidat persis); G3a OPEN |
| FR-ADM-CUS-09 | Konsultasi tidak menambah Total Pelanggan; profil dibuat saat pesanan | Sistem | Customers | — | Belum | — | AT-01 | BELUM |

## 8. Admin — Laporan & Inventori (SRS §5.6, §14.4, §15, §16.9, §16.13)

| Requirement ID | Fitur | Aktor | Modul | Frontend | Backend | Database | Test | Status |
|---|---|---|---|---|---|---|---|---|
| FR-ADM-REP-01 | Filter laporan (Hari Ini … Tahun Ini, Rentang) | Admin | Reports | Implemented | Slice 8B | — | `GrossProfitTest` | IMPLEMENTED (Slice 8B) — partial `reports.period-bar` (sama dengan dashboard) |
| FR-ADM-REP-02 | Pendapatan kas = pembayaran − refund pada periode | Admin | Reports | Implemented | Slice 8B | `payments` | `GrossProfitTest` (AT-38) | IMPLEMENTED (Slice 8B) |
| FR-ADM-REP-03 | Biaya sparepart = modal komponen terpakai | Admin | Reports | Implemented | Slice 8B | `stock_movements` | `GrossProfitTest` (AT-36) | IMPLEMENTED (Slice 8B) — `part_usages.unit_cost` × qty bersih setelah retur; tanpa harga → Rp 0 + ditandai |
| FR-ADM-REP-04 | Laba kotor per pesanan selesai dikerjakan (§15) | Admin | Reports | Implemented | Slice 8B | `quotes`, `stock_movements` | `GrossProfitTest` (AT-35, AT-37) | IMPLEMENTED (Slice 8B) — tanggal riwayat ke Selesai (OD-11); klaim garansi = Rp 0 |
| FR-ADM-REP-05 | Grafik harian/mingguan/bulanan + perbandingan periode | Admin | Reports | Implemented | Slice 8B | — | `GrossProfitTest` | IMPLEMENTED (Slice 8B) — grafik kas bersih/laba kotor harian/mingguan/bulanan + delta vs periode sebelumnya |
| FR-ADM-REP-06 | Tabel Transaksi Berhasil (pesanan lunas) | Admin | Reports | Implemented | Slice 8B | `payments` | `GrossProfitTest` | IMPLEMENTED (Slice 8B) |
| FR-ADM-REP-07 | Ekspor Excel & PDF; inventori terpisah | Admin | Reports | Implemented | Slice 8B | — | `GrossProfitTest` | IMPLEMENTED (Slice 8B) — OD-25: CSV (BOM, `;`, anti CSV injection) laba kotor/kas/inventori + halaman cetak; ekspor tercatat di audit |
| FR-ADM-INV-01 | CRUD master sparepart | Admin | Inventory | Belum (tidak ada halaman) | Belum | `spare_parts` | AT-26 | TERBLOKIR OD-06, OD-15 |
| FR-ADM-INV-02 | Stok awal bertahap | Admin | Inventory | Belum | Belum | `spare_parts` | AT-26 | BELUM |
| FR-ADM-INV-03 | Catat masuk/pemakaian/retur/penyesuaian dengan qty, waktu, alasan, petugas, Order ID | Admin, Teknisi | Inventory | Belum | Belum | `stock_movements` | AT-32, AT-34 | BELUM |
| FR-ADM-INV-04 | Stok berkurang saat komponen benar-benar dipakai | Sistem | Repairs → Inventory | Implemented | Slice 5B | `part_usages`, `stock_movements` | AT-13, AT-29 (`RepairFlowTest`) | IMPLEMENTED |
| FR-ADM-INV-05 | Stok terkini tidak ikut filter tanggal; histori bisa difilter | Admin | Inventory | Dummy (ringkasan di Laporan) | Belum | `stock_movements` | AT-34 | BELUM |
| FR-ADM-INV-06 | Peringatan stok ≤ minimum; cegah negatif & pengurangan ganda | Sistem | Inventory | Belum | Belum | `spare_parts`, `stock_movements` | AT-30, AT-33 | BELUM |
| FR-ADM-INV-07 | Kompatibel banyak model HP (M:N) | Admin | Inventory | Belum | Belum | `spare_part_device_model`, `device_models` | rencana | TERBLOKIR OD-15 |
| FR-ADM-INV-08 | Diagnosis boleh tanpa sparepart | Sistem | Diagnosis | — | Belum | `diagnosis_part_needs` | rencana | BELUM |
| FR-ADM-INV-09 | Harga modal ≠ biaya sparepart ke pelanggan | Sistem | Inventory, Diagnosis | — | Belum | `spare_parts.cost_price`, `quotes` | AT-31 | BELUM |
| FR-ADM-INV-10 | Harga final per pesanan dinegosiasikan | Admin | Diagnosis | — | Belum | `quotes` | AT-10 | BELUM |
| FR-ADM-INV-11 | Sparepart terpakai tidak dihapus, dinonaktifkan; import Excel → V2 | Admin | Inventory | Belum | Belum | `spare_parts.is_active`* | rencana | BELUM |
| §14.4.1 (DEC-25) | Kategori Layanan & Kategori Sparepart terpisah, CRUD, nonaktifkan | Admin | Orders (layanan), Inventory (sparepart) | Kategori layanan: ada (`admin.kategori-layanan`, 3.2.2). Sparepart: belum | Kategori layanan: ada (`ServiceCategoryController`, belum commit). Sparepart: belum | `service_categories` (migration 3.2.2, belum dijalankan di dev), `spare_part_categories`* | Kategori layanan: `tests/Feature/Orders/ServiceCategoryManagementTest.php` | Kategori layanan: IMPLEMENTED 3.2.2, menunggu persetujuan final dan commit (D6, global, boleh kosong; AC-20 bagian 1; bagian 2 menunggu tabel `orders`). Kategori sparepart: TERBLOKIR OD-07, OD-15 (bagian OPEN) |
| §14.4.2 (DEC-26, DEC-27) | Data master minimal; stok awal 0; identifikasi baterai/LCD/konektor/tombol | Admin | Inventory | Belum | Belum | `spare_parts` | AT-26 | BELUM |
| §14.4.3 (DEC-28) | Stok masuk hanya Admin; harga modal terkini = pembelian terakhir; snapshot tidak berubah | Admin | Purchases, Inventory | Implemented | Slice 5A | `purchases`, `purchase_items`, `stock_movements`, `stock_balances.last_cost` | AT-27, AT-36 (`PurchaseFlowTest`) | IMPLEMENTED |
| §14.4.4 (DEC-29) | Pemakaian Admin/Teknisi; bertahap; banyak item; tidak bisa minus; anti double submit | Admin, Teknisi | Repairs → Inventory | Implemented | Slice 5B | `part_usages`, `stock_movements` | AT-28, AT-29, AT-30 (`RepairFlowTest`) | IMPLEMENTED |
| §14.4.5 (DEC-30) | Penyesuaian & pengembalian oleh Admin; transaksi baru merujuk awal; barang rusak terpisah | Admin | Inventory | Belum | Belum | `stock_movements` | AT-32 | TERBLOKIR OD-17 |
| §14.4.6 (DEC-31) | Ledger: semua mutasi, tidak dihapus, cari per sparepart/Order ID/tanggal, pagination | Admin | Inventory | Belum | Belum | `stock_movements` | AT-34 | BELUM |
| §14.4.7 (DEC-32) | Alert stok minimum; status Stok Habis; stok 0 tidak bisa dipilih | Admin, Teknisi | Inventory | Belum | Belum | `spare_parts` | AT-33 | BELUM |
| §14.4.8 / §14.4.9 (DEC-33) | Hak akses inventori; teknisi tidak melihat harga modal & riwayat pembelian | Admin, Teknisi | Inventory | Belum | Belum | — | AT-31 | BELUM |
| §16.9 | Retur supplier: Admin; barang retur terpisah dari stok tersedia; hasil tukar/uang kembali/ditolak | Admin | Purchases | Implemented | Slice 7A | `supplier_returns`, `supplier_return_outcomes` | §16.16 #13 (`SupplierReturnTest`) | IMPLEMENTED |
| §15.1–§15.3 (DEC-34) | Laba Kotor = harga servis final − snapshot modal terpakai; tanpa gaji/operasional; terpisah dari Pemasukan Kas | Admin | Reports | Implemented | Slice 8B | `quotes`, `stock_movements` | `GrossProfitTest` (AT-35, AT-37) | IMPLEMENTED (Slice 8B) |
| §14.2.3 (DEC-16) | Pemasukan Kas Hari Ini termasuk DP; bruto vs bersih setelah refund dibedakan | Admin | Reports | Implemented | Slice 8B | `payments` | `AdminDashboardTest`, `GrossProfitTest` (AT-38) | IMPLEMENTED (Slice 8A dashboard, 8B laporan) |
| §16.13 | Laporan harian/bulanan/tahunan; banding tahun berjalan vs sebelumnya; data lama tidak dihapus | Admin | Reports | Implemented | Slice 8B | semua tabel transaksi | `AnnualReportTest` (§16.16 #16) | IMPLEMENTED (Slice 8B) — `/admin/laporan/tahunan`, per bulan + s/d bulan ini |

## 9. Teknisi — Dashboard & Antrean (SRS §6.1, §6.2)

| Requirement ID | Fitur | Aktor | Modul | Frontend | Backend | Database | Test | Status |
|---|---|---|---|---|---|---|---|---|
| FR-TEK-DSH-01 | Dashboard personal berdasarkan akun login | Teknisi | Repairs | Dummy | Belum | — | rencana | BELUM — OD-22 FINAL: isolasi per role & cabang, bukan per individu (D5, D8); SPESIFIKASI 3.2.7 (kartu yang bisa dihitung) |
| FR-TEK-DSH-02 | Empat card: Antrean Hari Ini, Perlu Diagnosis, Sedang Dikerjakan, Selesai Minggu Ini | Teknisi | Repairs | Implemented | Slice 8A | `order_assignments`, `diagnoses` | `TechnicianDashboardTest` | IMPLEMENTED (Slice 8A) |
| FR-TEK-DSH-03 | Selesai Minggu Ini = perbaikan teknis selesai, bukan pembayaran/penyerahan | Teknisi | Repairs | Implemented | Slice 5B | `repairs.technical_done_at` | `RepairFlowTest` | IMPLEMENTED |
| FR-TEK-DSH-04 | Hapus card Rata-rata Diagnosis | Teknisi | Repairs | Implemented | Slice 8A | — | `TechnicianDashboardTest` | IMPLEMENTED (Slice 8A) — card tidak ada |
| FR-TEK-DSH-05 | Tepat Waktu → Menunggu Review Admin | Teknisi | Repairs | Implemented | Slice 8A | `diagnoses` | `TechnicianDashboardTest` | IMPLEMENTED (Slice 8A) |
| FR-TEK-DSH-06 | Perlu Revisi Admin → Diagnosis Perlu Revisi | Teknisi | Repairs | Implemented | Slice 8A | `diagnoses` | `TechnicianDashboardTest` | IMPLEMENTED (Slice 8A) |
| FR-TEK-DSH-07 | Grafik diagnosis selesai mingguan dari DB | Teknisi | Repairs | Implemented | Slice 8A | `diagnosis_versions` | `TechnicianDashboardTest` | IMPLEMENTED (Slice 8A) — versi diagnosis final per hari, Senin–Minggu |
| FR-TEK-DSH-08 | Diagnosis selesai ≠ perbaikan teknis selesai ≠ pesanan selesai | Sistem | Repairs, Orders | Implemented | Slice 5B | `repairs` | `RepairFlowTest` | IMPLEMENTED |
| FR-TEK-DSH-09 | Tombol Lanjutkan membuka diagnosis/pesanan yang benar (Order ID) | Teknisi | Repairs | Dummy | Belum | — | rencana | BELUM |
| FR-TEK-DSH-10 | Simpan & lanjutkan beberapa pekerjaan | Teknisi | Diagnosis | Dummy (localStorage) | Belum | `diagnosis_versions` | AT-06 | BELUM |
| FR-TEK-DSH-11 | Satu sumber diagnosis; harga final oleh Admin | Sistem | Diagnosis | — | Belum | `diagnoses` | AT-07, AT-10 | BELUM |
| FR-TEK-DSH-12 | Prioritas & tugas tertunda dari DB, dibatasi sesuai akun | Teknisi | Repairs | Dummy | Belum | `orders.priority`, `order_assignments` | AT-04 | SPESIFIKASI 3.2.7 — prioritas dari `orders.priority`; dibatasi penugasan aktif cabang (OD-22 FINAL) |
| FR-TEK-ANT-01 | Antrean tidak terkunci urutan; urutan = rekomendasi prioritas | Teknisi | Repairs | Dummy | Belum | `orders`, `order_assignments` | AT-06 | SPESIFIKASI 3.2.7 — urut prioritas lalu waktu dibuat; AC-15 |
| FR-TEK-ANT-02 | Paralel antar teknisi pada pesanan berbeda | Teknisi | Orders | — | Belum | `order_assignments` | AT-05 | BELUM — V1 akun Teknisi bersama (OD-22 FINAL, D8); paralel antar individu tidak dibedakan sistem |
| FR-TEK-ANT-03 | Buka beberapa pekerjaan tanpa menunggu | Teknisi | Repairs | Dummy | Belum | — | AT-06 | BELUM |
| FR-TEK-ANT-04 | Admin ubah prioritas & penugasan ulang dengan histori | Admin | Orders | Belum | Belum | `orders.priority`, `order_priority_changes`*, `order_assignments` | AT-22 | SPESIFIKASI 3.2.6 — D13, PRIO-1 (CR-3.2-2); PRIO-1a OPEN (prioritas pada status terminal; menghalangi penyelesaian 3.2.6, bukan awal pengerjaan); AC-13, AC-37, AC-38 |
| FR-TEK-ANT-05 | Satu teknisi utama per pesanan pada satu waktu | Sistem | Orders | — | Belum | `order_assignments` (satu aktif) | rencana | SPESIFIKASI 3.2.6 — ≤ 1 penugasan aktif via constraint; AC-13 |
| FR-TEK-ANT-06 | Status tugas diagnosis (6 nilai §7.2) | Teknisi | Diagnosis | Dummy* (label belum sesuai) | Belum | `diagnoses.task_status` | rencana | BELUM — 6 status diagnosis FINAL (G11b); Slice 3 |
| FR-TEK-ANT-07 | Tombol aksi mengikuti status (Buka/Lanjutkan/Perbaiki/Lihat Hasil) | Teknisi | Repairs | Dummy | Belum | — | rencana | BELUM |
| FR-TEK-ANT-08 | Hapus Estimasi Selesai → jumlah Prioritas Tinggi | Teknisi | Repairs | Dummy* (masih "Estimasi Selesai") | Belum | `orders.priority` (CR-3.2-2) | rencana | SPESIFIKASI 3.2.7 — `orders.priority` (CR-3.2-2); perubahan frontend wajib |
| FR-TEK-ANT-09 | Draft per pesanan tidak saling menimpa | Teknisi | Diagnosis | Dummy (localStorage satu kunci) | Belum | `diagnosis_versions` | AT-06 | BELUM |
| FR-TEK-ANT-10 | Akses pekerjaan Perbaikan setelah persetujuan tercatat | Teknisi | Repairs | Implemented | Slice 5B | `quote_decisions` | `RepairFlowTest` | IMPLEMENTED |
| FR-TEK-ANT-11 | Status antrean/diagnosis terpisah dari status servis | Sistem | Diagnosis, Orders | — | Belum | — | rencana | BELUM — status diagnosis terpisah dari status pesanan FINAL (G11b); Slice 3 |
| FR-TEK-ANT-12 | Teknisi hanya melihat/mengubah pekerjaan yang ditugaskan; ditegakkan di backend | Teknisi | Repairs, Orders | — | Parsial (role middleware Fase 1.2) | `order_assignments` | AT-04 | SPESIFIKASI 3.2.7 — OD-22 FINAL (penugasan aktif di cabang, D5); AC-15..17 |

## 10. Teknisi — Diagnosis Perangkat & Riwayat (SRS §6.3, §6.4, §16.7)

| Requirement ID | Fitur | Aktor | Modul | Frontend | Backend | Database | Test | Status |
|---|---|---|---|---|---|---|---|---|
| §6.3.1 | Info pesanan read-only (Order ID, pelanggan, perangkat, keluhan awal) | Teknisi | Diagnosis | Dummy | Belum | `orders` | rencana `DiagnosisDraftTest` | BELUM |
| §6.3.2 | Temuan, komponen bermasalah, tindakan/rekomendasi, foto (bisa lebih dari satu) | Teknisi, Admin | Diagnosis | Dummy* (field komponen & rekomendasi belum ada) | Belum | `diagnosis_versions`, `order_photos` | AT-24 | TERBLOKIR OD-10 |
| §6.3.3 / TECH-03 | Estimasi biaya sparepart & jasa + total + estimasi durasi; bukan harga final | Teknisi | Diagnosis | Dummy | Belum | `diagnosis_versions`* | AT-10 | TERBLOKIR OD-13 |
| §6.3.4 | Draft otomatis; Simpan & Lanjutkan Nanti; Kirim ke Admin; validasi sebelum kirim | Teknisi | Diagnosis | Dummy (localStorage) | Belum | `diagnosis_versions` | AT-06, AT-08 | BELUM |
| §6.3.5 / DEC-10 | Satu entitas diagnosis per order, banyak versi; notifikasi in-app ke Admin | Teknisi, Admin | Diagnosis | Dummy | Belum | `diagnoses`, `diagnosis_versions` | AT-07, AT-09 | BELUM (OD-26) |
| §16.7 | Admin maupun Teknisi mengisi/melanjutkan draft yang sama; tidak membuat duplikat | Admin, Teknisi | Diagnosis | Dummy | Belum | `diagnoses` (unique `order_id`) | §16.16 #1, #2 | BELUM (lihat OD-23) |
| §6.4.1 | Filter status & periode; status diagnosis dan servis dibedakan | Teknisi | Diagnosis | Dummy | Belum | — | AT-16 | BELUM |
| §6.4.2 | Daftar pekerjaan terbaru; hitungan "hasil bulan ini" = diagnosis dikirim | Teknisi | Diagnosis | Dummy | Belum | `diagnosis_versions` | AT-16 | BELUM |
| §6.4.3 | Panel detail: temuan, rekomendasi, estimasi, foto, timeline, catatan revisi, riwayat versi | Teknisi | Diagnosis | Dummy | Belum | `diagnosis_versions` | AT-09 | BELUM |
| §6.4.4 | Pemetaan status riwayat dari beberapa dimensi | Sistem | Diagnosis | Dummy | Belum | — | AT-16 | BELUM |
| §6.4.5 | Peningkatan: cari Order ID/model, foto diperbesar, timeline pelaku | Teknisi | Diagnosis | Dummy | Belum | — | rencana | BELUM |

## 11. Status & Transisi (SRS §7)

| Requirement ID | Fitur | Aktor | Modul | Frontend | Backend | Database | Test | Status |
|---|---|---|---|---|---|---|---|---|
| §7.1 | Status servis: `baru_dicatat`, `dalam_pemeriksaan`, `menunggu_persetujuan`, `dalam_perbaikan`, `siap_diambil`, `selesai`, `dibatalkan` + transisi sah | Admin | Orders | Dummy* (label UI berbeda: "Pesanan Diterima", "Perlu Validasi", dll.) | Belum | `orders.service_status`, `order_status_histories` | rencana `StatusTransitionTest` | BELUM — transisi awal SPESIFIKASI 3.2.6 (D11, D14); `dalam_perbaikan → dibatalkan` (G11a) Slice 5/6 |
| §7.2 | Status tugas diagnosis: `belum_dimulai` … `disetujui` | Teknisi, Admin | Diagnosis | Dummy* | Belum | `diagnoses.task_status` | rencana | BELUM — 6 status + aturan G11b FINAL; detail transisi di spesifikasi Slice 3 |
| §7.3 | Dimensi dipisahkan: servis, diagnosis, penawaran, keputusan, pembayaran (dihitung), serah terima, publikasi | Sistem | Semua | — | Belum | lihat tabel terkait | rencana | BELUM |

## 12. Persetujuan, Mode Servis, Pembatalan, Garansi, Privasi (SRS §14, §16)

| Requirement ID | Fitur | Aktor | Modul | Frontend | Backend | Database | Test | Status |
|---|---|---|---|---|---|---|---|---|
| §16.4 | Mode servis Ditunggu/Ditinggal; workflow sama | Admin | Orders | Belum | Belum | `orders.service_mode`* | §16.16 #5 | SPESIFIKASI 3.2.4 — N4; AC-33, AC-34 |
| §16.5 (APPROVAL-01) | Keputusan pelanggan dicatat Admin: keputusan, metode, waktu, akun Admin, catatan; terikat versi penawaran | Admin | Diagnosis | Belum | Belum | `quote_decisions` (+metode, catatan) | AT-20, §16.16 #3, #4 | BELUM |
| §16.5 | `quote_approval_tokens` tidak wajib V1 | — | — | — | — | tidak dibuat | — | DIGANTIKAN v0.6 |
| §14.2.4 / DEC-18 | Nomor alternatif per pesanan tanpa menimpa nomor utama | Admin | Orders | Belum | Belum | `orders.alt_phone` | AT-21 | SPESIFIKASI 3.2.4 — D4; G8 OPEN; AC-07 |
| §16.6 | Kerusakan tambahan: lapor Admin → versi penawaran baru + persetujuan sebelum dikerjakan | Teknisi, Admin | Repairs, Diagnosis | Implemented | Slice 5B | `repair_logs`, `quotes` | `RepairFlowTest` | IMPLEMENTED |
| §14.2.5 (DEC-19) | Teknisi perbaikan boleh berbeda; histori penugasan (sebelumnya, baru, Admin, waktu, alasan) | Admin | Orders | Belum | Belum | `order_assignments` | AT-22 | SPESIFIKASI 3.2.6 — histori di `order_assignments`; akun Teknisi bersama tidak diganti saat orang berganti (G10); AC-13 |
| §14.2.6 (DEC-20) | Foto per tahap: penerimaan wajib; diagnosis/proses/setelah opsional; internal saja; pengunggah & waktu | Admin, Teknisi | Orders | Belum | Belum | `order_photos` (+`is_initial`) | AT-23, AT-24 | Tahap penerimaan: SPESIFIKASI 3.2.4/3.2.5 (D2, G14; foto awal tidak dihapus/diganti; O5, G14a OPEN; AC-03, AC-04, AC-48, AC-49). Tahap lain: OPEN (OD-10) |
| §16.10 | Pembatalan setelah pengerjaan dimulai: pemeriksaan teknisi, keputusan Admin, refund manual tanpa rumus | Admin, Teknisi | Orders, Payments | Implemented | Slice 6 | `orders.cancellation_fee`, `payments` | §16.16 #14 (`PaymentFlowTest`) | IMPLEMENTED |
| §14.3.6 (DEC-24) | Refund penuh DP jika menolak sebelum perbaikan; refund transaksi terpisah | Admin | Payments | Implemented | Slice 6 | `payments` | AT-14 (`PaymentFlowTest`) | IMPLEMENTED |
| §14.3.1–§14.3.4 (DEC-21, DEC-22) | Masa garansi standar per komponen; LCD via dropdown; masa tersimpan per item | Admin | Warranties, Inventory | Implemented | Slice 7B | `warranty_items`, `spare_part_categories.warranty_days` | `WarrantyClaimTest` | IMPLEMENTED |
| §14.3.5 (DEC-23), §16.11 | Klaim garansi: Order ID asal, item, pemeriksaan teknisi, keputusan Admin, gratis bagi pelanggan, biaya & stok tetap dicatat | Admin, Teknisi | Warranties | Implemented | Slice 7B | `warranty_claims`, `orders.warranty_of_order_id` | AT-25 (`WarrantyClaimTest`) | IMPLEMENTED |
| §14.2.1 / §16.12 (DEC-14) | Akses perangkat: persetujuan pelanggan, terenkripsi (dapat dibaca kembali), masked, akses dicatat tanpa nilai, tidak publik/log, dihapus setelah serah terima/pengembalian | Admin, Teknisi | Orders | Belum | Belum | `order_device_accesses`* (usulan TS-2) | §16.16 #15 | SPESIFIKASI 3.2.3–3.2.7 — G1 FINAL: hapus saat `selesai`/`dibatalkan` (CR-3.2-4); dilihat hanya Admin cabang pesanan dan akun Teknisi dengan penugasan aktif (D5/AR-4); akses dicatat tanpa nilai di audit keamanan terpisah dari riwayat aktivitas (rancangan TS-3 OPEN; AC-57); penghapusan dari backup = TS-2 OPEN; G1a, G1b, TS-1 OPEN |

## 13. Integritas, Keuangan, Keamanan (SRS §9, §16.15) — Non-functional & business rules

| Requirement ID | Fitur | Aktor | Modul | Frontend | Backend | Database | Test | Status |
|---|---|---|---|---|---|---|---|---|
| §9.1 | Nomor nota unik: sequence per bulan + row lock | Sistem | Orders | — | Belum | `order_number_sequences` | AT-02 | SPESIFIKASI 3.2.3 — D1, G13; AC-01, AC-54 |
| §9.1 | Penugasan ulang menutup assignment lama dalam satu transaksi; satu aktif | Sistem | Orders | — | Belum | `order_assignments` | AT-22 | SPESIFIKASI 3.2.6 — AC-13 |
| §9.1 | Status hanya lewat StatusTransitionService + riwayat | Sistem | Orders | — | Belum | `order_status_histories` | rencana | SPESIFIKASI 3.2.6 — AC-09, AC-11 |
| §9.1 | Dalam Perbaikan hanya setelah persetujuan versi relevan | Sistem | Orders, Diagnosis | — | Belum | — | rencana | BELUM |
| §9.1 | Penawaran disetujui tidak diedit; perubahan = versi baru | Sistem | Diagnosis | — | Belum | `quotes` | rencana | BELUM |
| §9.1 | Stok tidak negatif; mutasi dikunci + idempotency key | Sistem | Inventory | — | Belum | `stock_movements` | AT-13, AT-30 | BELUM |
| §9.1 | Pembayaran memakai idempotency key | Sistem | Payments | Implemented | Slice 6 | `payments.submission_token` | `PaymentFlowTest` | IMPLEMENTED |
| §9.1 | Data transaksi tidak dihapus fisik; FK RESTRICT; constraint unik (1 diagnosis/order, 1 keputusan/versi, 1 serah terima/order) | Sistem | Semua | — | Belum | semua | rencana | BELUM |
| §9.2 | Total tagihan, pembayaran bersih, status bayar (Belum/DP-Sebagian/Sudah), modal terpakai, DECIMAL(12,2), DATETIME | Sistem | Payments, Reports | Implemented (rupiah bulat, bukan DECIMAL) | Slice 6 | `payments`, `stock_movements` | AT-14, AT-15 | IMPLEMENTED |
| §9.3 | Login session + bcrypt; role di `users.role`, tidak dipilih di form; registrasi tertutup | Admin, Teknisi | Authentication, Users | Ada | Ada | `users` | `LoginTest`, `AuthenticationSecurityTest` | SELESAI (Fase 1.2) |
| §9.3 | Middleware role | Admin, Teknisi | Authentication | — | Ada | — | `RoleAccessTest` | SELESAI (Fase 1.2) |
| §9.3 | Policy per order/penugasan; teknisi tidak bisa membuka order lain via URL/ID | Teknisi | Orders | — | Belum | `order_assignments` | AT-04 | SPESIFIKASI 3.2.6/3.2.7 — OD-22 FINAL; akses setelah penugasan berakhir = G1b OPEN; AC-16, AC-18, AC-51 |
| §9.3 | Form publik: validasi, CSRF, **throttle**, tipe & ukuran file, penyimpanan privat | Pelanggan | Consultations | Ada | Parsial (validasi & CSRF ada; **throttle belum**; file belum disimpan) | — | rencana | BELUM |
| §9.3 | Harga modal, catatan internal, akses perangkat tidak dikirim ke halaman publik | Sistem | Tracking | — | Belum | — | AT-10 | BELUM |
| §9.3 / §16.15 | Audit log perubahan penting tanpa secret | Sistem | Support | — | Belum | `audit_logs` | rencana | BELUM — audit akses nilai akses perangkat: TS-3 OPEN (PHASE-3.2-ORDERS-SPEC.md §2.6, AC-57) |
| §16.15 | Semua halaman staf butuh autentikasi; otorisasi backend; rate limit login | Sistem | Authentication | — | Ada | — | `RoleAccessTest`, `LoginTest` | SELESAI (Fase 1.2) |
| §16.15 | Produksi: HTTPS, `APP_DEBUG=false`, secret di luar Git, cookie aman | Sistem | Deployment | — | Belum | — | checklist deploy | BELUM (fase deployment) |
| §16.15 | File via private storage + route/controller berotorisasi | Sistem | Support | — | Belum | — | rencana `PrivateFileAccessTest` | BELUM |
| §16.15 | Uji: normal, invalid, hak akses salah, kirim ganda, transaksi bersamaan, pemulihan | Sistem | Semua | — | — | — | per modul | BERLANJUT |
| §16.14 | Backup harian 30 & bulanan 12, terenkripsi, terpisah, mencakup file privat; restore diuji | Sistem | Deployment | — | Belum | — | §16.16 #17 | BELUM (fase deployment) |
| §2.2 / OD-24 | Session/queue database driver | Sistem | Konfigurasi | — | Parsial (tabel ada; `.env` masih `file`) | `sessions`, `jobs` | — | TERBLOKIR OD-24 |
| §16.2 (ARCH-01) | Modular Monolith, Feature-Based di `app/Modules` | — | Semua | — | Ada (kerangka) | — | `ModuleDependencyTest` | SELESAI (kerangka Fase 1.1) |
| §16.3 (TECH-ACCOUNT-01) | Akun Admin individual; satu akun Teknisi; nama teknisi opsional | Admin | Users | — | Parsial (akun & role selesai; nama teknisi opsional belum) | daftar teknisi* | `StaffProvisioningCommandTest` | PARSIAL (OD-21) |
| ADR-001 / OD-01 (FINAL) | Fondasi cabang sejak V1: `branches` satu cabang aktif, `branch_id` pada tabel relevan (ADR-001 §7.1), scope cabang terpusat; tanpa UI cabang/Owner | — | Support (+ semua modul bisnis) | — (tanpa UI) | Belum | `branches`, `users.branch_id`, kolom `branch_id` per tabel | `BranchInitializationTest`, `BranchScopeTest`, ADR-001 §4.5 | BELUM — fondasi 2.1, keputusan lengkap |
| ADR-001 §7.3 A | Konteks staf: Admin/Teknisi wajib `branch_id` valid; NULL, cabang tidak ditemukan, atau nonaktif → akses ditolak; tanpa fallback ke satu-satunya cabang aktif | Admin, Teknisi | Support (`StaffBranchContext` + middleware cabang staf) | — | Belum | `users.branch_id`, `branches` | `StaffBranchContextTest` | BELUM — fondasi 2.1 |
| ADR-001 §7.3 B | Konteks publik Customer: satu-satunya cabang aktif; 0 atau >1 → gagal tertutup; `branch_id` dari input Customer tidak otoritatif | Pelanggan | Support (`PublicBranchContext`) | — | Belum | `branches` | `PublicBranchContextTest` | BELUM — fondasi 2.1 |
| OD-34 (FINAL) | Cabang pertama `NS01` / `Nayla Service – Cabang ITC` / aktif disisipkan Migration A bila belum ada; bila sudah ada, nama harus persis dan aktif — berbeda → gagal tanpa mengubah data cabang | — | Support | — | Belum | `branches` | `BranchInitializationTest` (A1–A6) | BELUM — fondasi 2.1 |
| OD-35 (FINAL) | Akun Admin & Teknisi yang ada dihubungkan ke `NS01` lewat Migration C; total akun per role: 0 lewati, tepat 1 (NULL → `NS01`, sudah `NS01` → tetap, cabang lain → gagal), >1 → gagal; role tak dikenal → gagal; tanpa ID hardcoded; validasi dulu baru menulis; email/password/role/`is_active`/`updated_at` tidak berubah | Admin, Teknisi | Support, Users | — | Belum | `users.branch_id` | `StaffBranchAssignmentMigrationTest` (C1–C13) | BELUM — fondasi 2.1 |
| ADR-001 §7.3 C | Provisioning CLI: kode cabang eksplisit harus ditemukan & aktif; tanpa opsi → tepat satu cabang aktif atau gagal tertutup; akun tidak pernah dibuat tanpa `branch_id` valid | Admin (operator server) | Users (+ Support) | — (CLI) | Belum | `users.branch_id` | `StaffProvisioningBranchTest` (P1–P7) | BELUM — fondasi 2.1 |

---

## 14. Kriteria Penerimaan → Rencana Pengujian

| ID | Skenario (ringkas) | Modul | Rencana test | Status |
|---|---|---|---|---|
| AT-01 | Konsultasi tersimpan, tampil di Admin, tidak jadi pelanggan | Consultations | `ConsultationSubmissionTest`, `AdminConsultationTest` | BELUM |
| AT-02 | Dua admin simpan bersamaan → nomor unik | Orders | `OrderNumberGeneratorTest` (concurrency) | SPESIFIKASI 3.2.3 — AC-01 |
| AT-03 | Pelanggan lama terhubung via WA ternormalisasi; ambigu dikonfirmasi | Customers | `CustomerWhatsAppNumberTest`, `WhatsAppNumberTest`, `NormalizeCustomerPhonesMigrationTest`; rencana `CustomerMatchingTest` (3.2.4) | IMPLEMENTED 3.2.1 — normalisasi, AC-29 (halaman Pelanggan), AC-45 · SPESIFIKASI 3.2.4 — AC-06, AC-29 (form pesanan), AC-36 di form pesanan |
| AT-04 | Teknisi tidak bisa membuka order yang tidak ditugaskan | Orders | `OrderPolicyTest` | SPESIFIKASI 3.2.7 — OD-22 FINAL; AC-16 |
| AT-05 | Dua teknisi paralel | Orders | `OrderAssignmentTest` | BELUM — akun Teknisi bersama (OD-22 FINAL, D8); diuji sebagai penugasan per pesanan |
| AT-06 | Satu teknisi buka beberapa order; draft tidak saling menimpa | Diagnosis | `DiagnosisDraftTest` | BELUM |
| AT-07 | Diagnosis teknisi muncul di Admin dari sumber sama | Diagnosis | `DiagnosisReviewTest` | BELUM |
| AT-08 | Draft tidak tampil ke pelanggan | Tracking | `PublicTrackingTest` | BELUM |
| AT-09 | Setujui/minta revisi; alasan & versi lama tersimpan | Diagnosis | `DiagnosisReviewTest` | BELUM |
| AT-10 | Total penawaran bisa beda dari estimasi; pelanggan hanya lihat total resmi | Diagnosis, Tracking | `QuoteTest`, `PublicTrackingTest` | BELUM |
| AT-11 | Token persetujuan berbasis versi | — | — | DIGANTIKAN v0.6 (§16.5) |
| AT-12 | Penolakan membatalkan; perangkat belum kembali sampai serah terima | Diagnosis, Orders | `PaymentFlowTest` | IMPLEMENTED |
| AT-13 | Diagnosis tidak mengurangi stok; pemakaian mengurangi tepat sekali | Inventory | `RepairFlowTest` | IMPLEMENTED |
| AT-14 | DP sesuai tanggal diterima; refund mengurangi pembayaran bersih | Payments | `PaymentFlowTest` | IMPLEMENTED |
| AT-15 | Belum Selesai bila belum lunas/diserahkan | Orders | `PaymentFlowTest` | IMPLEMENTED |
| AT-16 | Riwayat teknisi hanya pekerjaan teknisi login; status dibedakan | Diagnosis | `WorkHistoryTest` | BELUM — riwayat penugasan baca-saja cabang sendiri: SPESIFIKASI 3.2.7 (AC-17; isi riwayat & akses setelah penugasan berakhir = G1b OPEN); bagian diagnosis Slice 3 |
| AT-17 | Statistik historis memakai timestamp riwayat | Reports | `AdminDashboardTest` | IMPLEMENTED (Slice 8A) |
| AT-18 | Link persetujuan tetap aktif | — | — | DIGANTIKAN v0.6 (§16.5) |
| AT-19 | Link lama tidak berlaku | — | — | DIGANTIKAN v0.6 (§16.5) |
| AT-20 | Keputusan manual: Admin, waktu, metode, catatan | Diagnosis | `QuoteDecisionTest` | BELUM |
| AT-21 | Nomor alternatif tanpa mengganti nomor utama | Orders | `OrderIntakeTest` | SPESIFIKASI 3.2.4 — AC-07 |
| AT-22 | Teknisi diagnosis ≠ teknisi perbaikan; histori penugasan | Orders | `OrderAssignmentTest` | SPESIFIKASI 3.2.6 — AC-13 |
| AT-23 | Pesanan tidak tersimpan tanpa foto penerimaan | Orders | `OrderIntakeTest` | SPESIFIKASI 3.2.4 — AC-03 |
| AT-24 | Foto tahap lain opsional; foto internal tidak tampil publik | Orders, Tracking | `OrderPhotoTest`, `PublicTrackingTest` | TERBLOKIR OD-10 |
| AT-25 | Klaim garansi valid gratis; stok/modal tetap dicatat | Warranties | `WarrantyClaimTest` | IMPLEMENTED |
| AT-26 | Sparepart stok 0; katalog bertahap | Inventory | `SparePartTest` | BELUM |
| AT-27 | Pembelian menambah stok, perbarui harga modal tanpa ubah snapshot lama | Purchases | `PurchaseFlowTest` | IMPLEMENTED |
| AT-28 | Satu order banyak sparepart; bertahap | Repairs/Inventory | `RepairFlowTest` | IMPLEMENTED |
| AT-29 | Pemilihan belum mengurangi stok; Simpan Pemakaian mengurangi | Repairs/Inventory | `RepairFlowTest` | IMPLEMENTED |
| AT-30 | Tolak pemakaian yang membuat stok negatif | Inventory | `RepairFlowTest` | IMPLEMENTED |
| AT-31 | Teknisi lihat stok, tidak lihat harga modal & riwayat pembelian | Inventory | `InventoryAccessTest` | BELUM |
| AT-32 | Koreksi = transaksi baru merujuk awal | Inventory | `RepairFlowTest` | IMPLEMENTED |
| AT-33 | Alert minimum; Stok Habis tidak bisa dipilih | Inventory | `StockAlertTest` | BELUM |
| AT-34 | Cari mutasi per sparepart/Order ID/tanggal; pagination | Inventory | `StockLedgerTest` | BELUM |
| AT-35 | Laba Kotor setelah servis selesai | Reports | `GrossProfitTest` | IMPLEMENTED (Slice 8B) |
| AT-36 | Perubahan harga modal tidak mengubah snapshot | Inventory, Reports | `PurchaseFlowTest`, `GrossProfitTest` | IMPLEMENTED (Slice 5A, 8B) |
| AT-37 | Gaji/operasional tidak dikurangkan | Reports | `GrossProfitTest` | IMPLEMENTED (Slice 8B) |
| AT-38 | Pemasukan Kas Hari Ini berdasar tanggal bayar, termasuk DP | Reports | `AdminDashboardTest`, `GrossProfitTest` | IMPLEMENTED (Slice 8A, 8B) |
| §16.16 #1–#2 | Draft diagnosis dilanjutkan Admin/Teknisi; kirim ke Admin; tidak tampil publik | Diagnosis | `DiagnosisDraftTest` | BELUM |
| §16.16 #3–#4 | Keputusan via komunikasi langsung/WA/telepon; tanpa OTP/login/tombol pelanggan | Diagnosis | `QuoteDecisionTest` | BELUM |
| §16.16 #5 | Ditunggu & Ditinggal workflow sama | Orders | `OrderIntakeTest` | BELUM |
| §16.16 #6–#7 | Hubungi via WhatsApp auto-status; ringkasan, cari, filter, detail, foto | Consultations | `AdminConsultationTest` | BELUM |
| §16.16 #8–#9 | Admin terpisah; akun Teknisi; nama teknisi opsional tidak menghambat | Users | `StaffProvisioningCommandTest` (sebagian ada) | PARSIAL |
| §16.16 #10–#13 | pcs; pembelian multi-item; pembelian mendadak; stok setelah simpan; retur 3 hasil | Purchases, Inventory | `PurchaseFlowTest`, `SupplierReturnTest` | IMPLEMENTED |
| §16.16 #14 | Pembatalan setelah dibongkar/dipasang: pemeriksaan + keputusan Admin; tanpa refund otomatis | Orders, Payments | `PaymentFlowTest` | IMPLEMENTED |
| §16.16 #15 | Akses perangkat terenkripsi, dibatasi, tidak publik, tidak di log, dihapus setelah serah terima | Orders | `DeviceAccessSecretTest` | SPESIFIKASI 3.2.3–3.2.7 — G1; AC-08, AC-50..53; TS-1..3 OPEN |
| §16.16 #16 | Laporan tahun berjalan vs sebelumnya | Reports | `AnnualReportTest` | IMPLEMENTED (Slice 8B) |
| §16.16 #17 | Backup harian/bulanan dapat dipulihkan | Deployment | prosedur restore | BELUM |
| §16.16 #18 | Struktur Modular Monolith tanpa microservices | Semua | `ModuleDependencyTest` | SELESAI (kerangka) |

> Catatan penomoran §16.16: SRS tidak memberi ID; nomor `#n` adalah urutan butir pada §16.16.

---

## 15. Register Keputusan FINAL → Penerapan

| Keputusan | Ditegakkan pada |
|---|---|
| DEC-01 nomor nota | FR-ADM-ORD-04/05, §9.1 |
| DEC-02 konsultasi | FR-PUB-02..06, §16.8 |
| DEC-03 form penerimaan | FR-ADM-ORD-02/03 |
| DEC-04/05/07 inventori, waktu pengurangan stok, servis tanpa sparepart | FR-ADM-INV-01..11, §14.4 |
| DEC-06 harga pelanggan vs modal | FR-PUB-09, FR-ADM-INV-09/10, §14.4.9 |
| DEC-08 dashboard teknisi | FR-TEK-DSH-01..12 |
| DEC-09 antrean teknisi | FR-TEK-ANT-01..12 |
| DEC-10 satu sumber diagnosis | §6.3.5, §16.7 |
| DEC-11 penolakan pelanggan | FR-PUB-12, FR-ADM-STS-09 |
| DEC-12 pembayaran & penyelesaian | FR-ADM-STS-10/11, §9.2 |
| DEC-13 detail diagnosis & riwayat | §6.3, §6.4 |
| DEC-14 akses perangkat | §14.2.1, §16.12 — G1 (16 Nov 2026) menggantikan D3/D15 |
| DEC-15 tanpa role Pemilik | Fase 1.2 (role `admin`/`teknisi` saja) |
| DEC-16 pemasukan kas harian | §14.2.3 |
| DEC-17 persetujuan pelanggan | diperbarui oleh §16.5 / APPROVAL-01 (link tidak wajib) |
| DEC-18 nomor alternatif | §14.2.4 — D4 (nama kontak G8 OPEN) |
| DEC-19 teknisi perbaikan | §14.2.5 |
| DEC-20 foto per tahap | §14.2.6 |
| DEC-21..24 garansi & refund DP | §14.3 |
| DEC-25..33 kategori, katalog, identifikasi, stok masuk, pemakaian, koreksi, ledger, minimum, hak akses | §14.4 |
| DEC-34 laba kotor | §15 |
| APPROVAL-01, CONSULT-01, TECH-ACCOUNT-01, ARCH-01 | §16.5, §16.8, §16.3, §16.2 |
