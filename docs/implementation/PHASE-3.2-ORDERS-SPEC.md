# Spesifikasi Fase 3.2 — Penerimaan Pesanan, Penugasan, dan Antrean Teknisi

- **Status dokumen:** draf konsolidasi keputusan (16 November 2026), revisi koreksi terbatas
  (G11a, PRIO-1a, audit tanpa nilai, G1b, TS-2, ID kanonik), **menunggu review pemilik proyek**.
- **Status implementasi:** 3.2.1 **IMPLEMENTED** (normalisasi WhatsApp, H3/H3a, migration data `+62`);
  3.2.2 **IMPLEMENTED** (commit `2a44ac5`; kategori layanan, T2, T3; AC-20 bagian kedua menunggu
  tabel `orders`); 3.2.3 **IMPLEMENTED** (`5bac028`; skema 8 tabel, enum, model, `OrderNumberGenerator`,
  `DeviceAccessVault`, T1, T5; keputusan §1.1a); 3.2.4 **IMPLEMENTED** (`c5d9436`; form penerimaan,
  kandidat + ringkasan + riwayat, H3, foto, idempotensi; nomor alternatif memakai aturan WA G3 [R]);
  3.2.5 **IMPLEMENTED** (`44e7685`; daftar & detail dari DB, foto awal/tambahan O5/G14a,
  koreksi G12a, lihat nilai akses + audit TS-3, tautan riwayat di detail pelanggan); 3.2.6 **IMPLEMENTED**
  (`18eff1f`; penugasan, transisi status, prioritas + PRIO-1a, O8, `OrderPolicy`); 3.2.7 **IMPLEMENTED**
  (`e879421`; antrean, dashboard terhitung, detail baca-saja, foto + lihat nilai saat penugasan aktif,
  riwayat G1b; `TechnicianWorkload`, `OrderPolicy::viewAsTechnician`); 3.2.8 **IMPLEMENTED**
  (`7f9a453`; `orders:prune-orphan-photos` + jadwal 03:00 WIB T4, uji AC-24 semua route Orders,
  uji kebocoran AC-52). **Fase 3.2 selesai.** Follow-up (2 Des 2026): throttle lihat nilai akses
  10/menit per akun, halaman Audit Log Admin, halaman dummy Update Status → redirect ke daftar pesanan.
- **Pembaruan 10 Desember 2026 (uji coba di toko):** beberapa keputusan di bawah diganti oleh
  **CR-UJI-1..8** (OPEN-DECISIONS bagian G): kebutuhan awal dihapus, mode layanan wajib + ganti cepat,
  foto penerimaan opsional, penugasan otomatis, Dalam Pemeriksaan/Siap Diambil otomatis, keputusan
  langsung pelanggan Ditunggu. Baris yang terdampak diberi tanda **Diubah CR-UJI-n**.
- **Pembaruan 1 Desember 2026:** usaha punya **3 toko** — data 3 cabang disiapkan (NS01 ITC, NS02
  Serpong, NS03 Cisauk); stok sparepart per cabang; retur ke supplier = tukar barang atau potong nota
  (lihat ADR-001 §8, OPEN-DECISIONS OD-06, OD-36).
- **Kondisi kode:** commit `dbfab56` (Customers Fase 3.1) dan `d7250e6` (normalisasi WhatsApp Fase
  3.2.1 sudah diimplementasikan), `2a44ac5` (3.2.2). Di Orders, hanya `ServiceCategoryController` (3.2.2)
  yang memakai data nyata; controller Orders lain, Repairs, dan Diagnosis masih stub yang
  mengembalikan view dummy.
- **Sumber, urut prioritas:**
  1. keputusan terbaru pemilik proyek (1 Desember 2026, lalu 16 November 2026);
  2. keputusan terdahulu yang belum diganti;
  3. SRS v0.6 (`SRS_Nayla_Service_v0.6_Konsolidasi_Final.docx`) untuk hal yang belum diubah;
  4. rekomendasi teknis **[R]** — hanya usulan, bukan keputusan.
- **Rujukan halaman SRS:** file DOCX tidak menyimpan nomor halaman cetak. "Blk" = blok hasil
  ekstraksi: Blk 1 = §0–§13, Blk 2 = §14, Blk 3 = §15, Blk 4 = §16.
- **Dokumen terkait:** [OPEN-DECISIONS.md](OPEN-DECISIONS.md) (register lintas fase),
  [REQUIREMENT-MATRIX.md](REQUIREMENT-MATRIX.md), [MODULE-MAP.md](MODULE-MAP.md),
  [ADR-001](../architecture/ADR-001-multi-cabang.md).

Label: **FINAL** = disetujui pemilik · **SUPERSEDED** = diganti keputusan lebih baru ·
**OPEN** = belum diputuskan · **[R]** = rekomendasi teknis (bukan keputusan) · **CR** = scope change
terhadap SRS. Status implementasi dipisahkan dari status keputusan: keputusan FINAL/DISETUJUI
**tidak** berarti kode atau test sudah ada.

---

## 0. Konvensi ID (kanonik)

Satu ID = satu arti. Draf sebelumnya memakai label huruf tunggal (A–O) di samping ID bernomor,
sehingga satu huruf bisa bentrok dengan seri lain (mis. **K** = status diagnosis vs **K1–K8** =
konflik SRS; **H** = akun bersama vs **H1–H3a** = riwayat pelanggan; **C** = foto vs **RP-1/RP-2** =
ringkasan; **N** = foto tambahan vs **N1–N4** = profil; **O** = ringkasan vs **O5–O8**; **G** =
prioritas vs seri **G1–G14**). Mulai revisi ini hanya ID kanonik yang dipakai. **Isi keputusan
tidak berubah** — hanya labelnya.

| Seri kanonik | Arti | Catatan |
|---|---|---|
| D1–D15 | Keputusan bisnis/arsitektur Fase 3.2 putaran awal | D3/D15 SUPERSEDED oleh G1 |
| G1–G14 (+ sufiks `a`/`b`) | Nomor pertanyaan audit 3.2. ID menunjuk **topik**; status (OPEN/FINAL/SUPERSEDED) melekat pada topik itu | G1, G1a, G1b, G2, G3, G6, G8, G10, G11a, G11b, G12, G12a, G13, G14, G14a FINAL; G3a OPEN |
| N1–N4, H1–H3a | Keputusan profil dan riwayat pelanggan | — |
| RP-1, RP-2 | Ringkasan riwayat pelanggan (sebelumnya C1/C2) | — |
| PRIO-1, PRIO-1a | PRIO-1 = histori prioritas (FINAL, sebelumnya P1); PRIO-1a = prioritas pada status terminal (OPEN) | — |
| O5–O8 | Pertanyaan OPEN lanjutan | — |
| AR-1–AR-4 | Keputusan arsitektur | — |
| T1–T5 | Persetujuan teknis file/konfigurasi | T1–T5 disetujui (T4: 2 Des 2026) |
| TS-1–TS-3 | Rancangan keamanan teknis akses perangkat | TS-1, TS-2 (opsi TS-2-B), TS-3 FINAL |
| KS-1–KS-8 | Konflik SRS (§9) | Sebelumnya K1–K8 |
| CR-3.2-1–7 | Scope change terhadap SRS (§7.1) | — |
| AC-01–AC-57 | Acceptance criteria | — |
| F1.2-… | Keputusan Fase 1.2 yang dirujuk dokumen ini | Hanya F1.2-C7 |

ID SRS (FR-…, AT-…, DEC-…, TECH-…, OPEN-…, §…) dan ID OD-01…OD-35 **tidak diubah**.

**Ruang nama terpisah (tidak diubah):** kode kasus uji slice 2.1 — Migration A `A1–A6`, Migration C
`C1–C13`, provisioning CLI `P1–P7` (PHASE-2-ROADMAP.md §3, ADR-001) — sudah dirujuk oleh test yang
sudah di-commit (`tests/Feature/Support/Branch/*`), sehingga tidak diganti. Kode ini selalu ditulis
bersama konteksnya ("Migration C C1–C13", "provisioning P1–P7") dan **bukan** ID keputusan. Karena
itu ID keputusan Fase 3.2 yang dulu memakai `C1/C2` dan `P1` diganti menjadi `RP-1/RP-2` dan
`PRIO-1` agar satu ID hanya punya satu arti.

**Pemetaan label lama → ID kanonik**

| Label lama | ID kanonik | Isi (tidak berubah) |
|---|---|---|
| A | D9 | WA `+62` di database, tampilan `08` |
| C | D2 | Foto awal tidak dihapus/diganti; foto tambahan boleh |
| E, OD-B | D6 / D7 / D12 | Kategori layanan global opsional; kebutuhan awal wajib |
| F, OD-A | D11 / D14 | `baru_dicatat` → `dalam_pemeriksaan` oleh Admin, syarat penugasan aktif; Teknisi tidak ubah status |
| G, OD-C, "koreksi 1" | D13 / PRIO-1 | Prioritas di `orders` + histori |
| H (pada "D5 / H") | D5 | Teknisi hanya lihat penugasan aktif |
| H (pada "D8 / H") | D8 | Akun Teknisi bersama, tanpa klaim identitas individual |
| H (G10) | G10 | Pergantian orang di akun bersama tidak mengganti penugasan |
| I | D4 | Nomor alternatif |
| J | G11a | Pembatalan berbasis kondisi sparepart |
| K (keputusan) | G11b | Enam status diagnosis |
| K1–K8 (konflik) | KS-1–KS-8 | Konflik SRS |
| L | G12 | Data penerimaan terkunci + koreksi |
| M | G13 | Digit nomor nota bertambah > 9999 |
| N | G14 | Foto boleh ditambah setelah pesanan dibuat |
| O | RP-1 / RP-2 | Ringkasan riwayat pelanggan |
| C1 / C2 (keputusan 3.2) | RP-1 / RP-2 | Ringkasan riwayat pelanggan; bentrok dengan kasus uji Migration C C1–C13 |
| P1 (keputusan 3.2) | PRIO-1 | Histori perubahan prioritas; bentrok dengan kasus uji provisioning P1–P7 |
| P1a (draf revisi sebelumnya) | PRIO-1a | Prioritas pada status terminal (OPEN) |
| C7 (keputusan Fase 1.2, dirujuk OD-23) | F1.2-C7 | Admin tidak membuka halaman `/teknisi/*`; bentrok dengan kasus uji Migration C C7 |

## 1. Decision Register Fase 3.2

### 1.1 Keputusan bisnis FINAL

| ID | Keputusan | Menutup / mengubah | Slice |
|---|---|---|---|
| **D1 / G13** | Nomor nota `NS01-YYMM-0001`: kode cabang + periode + urut. Unik per cabang (dan unik global karena memuat kode cabang). Reset tiap bulan. Tidak boleh duplikat; nomor terpakai tidak dipakai ulang (termasuk pesanan batal). Lebih dari 9999 → digit bertambah otomatis (`NS01-2611-10000`). | OD-03; CR atas contoh FR-ADM-ORD-04 `NS-YYMM-0001` | 3.2.3 |
| **D2** | Foto penerimaan wajib 1–5, JPG/JPEG/PNG, ≤ 5 MB per foto, disk privat. Foto penerimaan awal **tidak boleh dihapus atau diganti**. Foto tambahan boleh ditambahkan setelah pesanan dibuat. Foto awal dan tambahan dapat dibedakan dalam riwayat. | OD-10 (bagian penerimaan) | 3.2.4, 3.2.5 |
| **G14** | Foto boleh ditambah setelah pesanan dibuat; foto penerimaan asli tetap dipertahankan. | — | 3.2.5 |
| **G1** | Akses perangkat: PIN/password/pola **disimpan sementara** di pesanan terkait (bukan di profil pelanggan), wajib terenkripsi, tanpa plaintext di database. Disembunyikan secara default. Hanya Admin cabang pesanan dan akun Teknisi yang mempunyai **penugasan aktif pada pesanan itu di cabangnya** (D5, AR-4) yang boleh melihat; akses setelah penugasan berakhir mengikuti G1b (§1.1d): nilai ditutup. Tidak boleh muncul di log, notifikasi, atau riwayat aktivitas. Dihapus saat pesanan `selesai` atau `dibatalkan`. Tidak ada empat pilihan "status akses perangkat" rancangan lama. | Menggantikan D3/D15. Menutup sisi bisnis OD-14. | 3.2.3–3.2.7 |
| **D4** | Nomor alternatif opsional, per pesanan, bukan nomor antrean, tidak mengubah nomor utama profil. Tidak ada fitur antrean atau identitas kontak alternatif tambahan. | OD-12 (nama kontak = G8 FINAL) | 3.2.3 |
| **D5** | Teknisi hanya melihat pesanan dengan penugasan aktif di cabangnya; riwayat penugasan lama baca-saja. (Isi riwayat dan akses setelah penugasan berakhir = G1b FINAL, §1.1d, §2.11.) | OD-22 opsi (a) | 3.2.7 |
| **D6 / D7 / D12** | Kategori layanan opsional, global, katalog boleh kosong. ~~Kebutuhan awal wajib, teks bebas.~~ **Diubah CR-UJI-1 (10 Des 2026, OPEN-DECISIONS bagian G).** Kategori sparepart di fase inventori. | OD-07 (kategori layanan), OD-15 (boleh kosong) | 3.2.2 |
| **D8** | Akun Teknisi tetap dipakai bersama. Nama teknisi individual ditunda. Sistem **tidak boleh mengklaim** dapat membedakan Teknisi A atau B lewat akun bersama. | OD-21 ditunda | — |
| **G10** | Teknisi A berhalangan, Teknisi B melanjutkan → penugasan sistem **tidak perlu diganti**. Teknisi yang melanjutkan wajib membaca progres sebelumnya. Progres baru = catatan baru; riwayat progres tidak boleh ditimpa atau dihapus. | Menggantikan rekomendasi lama G10 | Catatan progres: Slice 3/5 |
| **D9** | WA kanonik `+62` di database, tampilan `08`. Input `08`/`62`/`+62` → `+62`. Cari `08…` menemukan `+62…`. Tanpa unique. Tanpa penggabungan otomatis. | FR-ADM-ORD-08 | 3.2.1 |
| **G3** | Nomor WhatsApp hanya **nomor HP/seluler Indonesia**. Input `08…`, `62…`, `+62…` diterima bila setelah awalan langsung diikuti angka `8`. Database `+628…`, tampilan `08…`. Ditolak: nomor tanpa awalan Indonesia (mis. `81234567890`), nomor luar negeri (mis. `+60123456789`), dan nomor telepon tetap (mis. `021…`, `+6221…`). Batas panjang: G3a (OPEN). Berlaku juga untuk formulir konsultasi publik (FR-PUB-02; persetujuan pemilik 16 Nov 2026). | Melengkapi D9; FR-ADM-ORD-08, FR-PUB-02 | 3.2.1; Consultations |
| **N1–N4** | Satu orang satu profil utama; satu nomor boleh dipakai banyak profil; kandidat menampilkan semua profil dengan nomor itu; Admin memilih atau membuat profil baru; riwayat per `customer_id`; mode layanan `ditunggu`/`ditinggal` ~~opsional~~ **wajib**, bukan status, bukan prioritas. **Diubah CR-UJI-2 (10 Des 2026, OPEN-DECISIONS bagian G).** | AT-03, §16.4 | 3.2.4 |
| **H1** | Riwayat dan hitungan hanya dari cabang Admin yang login. Profil global. Detail pesanan cabang lain tidak bisa dibuka. | OD-02 (profil global) | 3.2.4, 3.2.5 |
| **H2** | Form menampilkan 10 riwayat terbaru + "Lihat Semua Riwayat" (tetap terbatas cabang). | — | 3.2.4, 3.2.5 |
| **H3** | Nomor sudah dipakai profil lain → peringatan + konfirmasi "orang berbeda" wajib sebelum profil baru dibuat. | — | 3.2.1, 3.2.4 |
| **H3a** | Aturan peringatan + konfirmasi yang sama berlaku saat nomor profil **diubah** menjadi nomor yang sudah dipakai profil lain. | — | 3.2.1 |
| **RP-1 / RP-2** | Ringkasan per profil, hanya cabang login: total (termasuk batal), berjalan, selesai, dibatalkan, pesanan terakhir (`max(created_at)`). Label **"Pesanan terakhir"**, bukan "Tanggal servis terakhir". | — | 3.2.4 |
| **D11 / D14** | Pesanan baru `baru_dicatat`. ~~Admin secara eksplisit mengubah ke `dalam_pemeriksaan`~~; syarat: penugasan aktif. ~~Teknisi tidak mengubah status pesanan langsung. Penugasan boleh menyusul.~~ **Diubah CR-UJI-4 dan 5 (10 Des 2026, OPEN-DECISIONS bagian G).** Status pindah saat Mulai Diagnosis; teknisi cabang ditugaskan otomatis. | Celah §7.1 | 3.2.6 |
| **D13 / PRIO-1** | Prioritas `normal`/`tinggi`, default `normal`. Hanya Admin yang mengubah. Disimpan di **pesanan**, bukan penugasan (CR atas §8 tabel 7). Setiap perubahan punya histori: nilai lama, nilai baru, pengguna, waktu. (Boleh tidaknya diubah pada status terminal = PRIO-1a OPEN.) | FR-TEK-ANT-04 | 3.2.3, 3.2.6 |
| **G11a** | Pembatalan berbasis kondisi sparepart (rinci §2.10): (1) sparepart **boleh diuji coba** pada perangkat — uji coba **bukan** penggunaan permanen; (2) setelah diuji, bila sparepart masih utuh, layak digunakan kembali, **dan** dapat dikembalikan → pesanan boleh dibatalkan (mis. sparepart tidak menyelesaikan masalah, harga tidak disepakati); (3) bila sparepart rusak, sudah digunakan secara permanen, tidak dapat dikembalikan, atau tidak dapat digunakan kembali → pembatalan **tidak diperbolehkan berdasarkan alasan tersebut**. Ketiga syarat pada (2) berlaku untuk pembatalan yang **didasarkan pada kondisi sparepart**, bukan untuk semua pembatalan. Admin mencatat alasan + kondisi sparepart; kondisi dikonfirmasi bersama teknisi. Disetujui → `dibatalkan`, riwayat tetap. **Tidak** disederhanakan menjadi "sudah dibongkar/diuji = tidak boleh batal". Pesanan tanpa sparepart = O6 (OPEN). | Melengkapi §16.10; menyelesaikan KS-1 (§7.1 vs §16.10) | Slice 5/6 (3.2: batal sebelum perbaikan) |
| **G11b** | Enam status diagnosis (Belum Dimulai, Sedang Diagnosis, Draft Tersimpan, Menunggu Review Admin, Diagnosis Perlu Revisi, Diagnosis Disetujui), terpisah dari status pesanan. Draft dapat dilanjutkan. Admin dapat minta revisi. Revisi tidak menghapus versi sebelumnya. Diagnosis disetujui Admin ≠ pelanggan menyetujui harga. | §7.2, FR-TEK-ANT-11 | Slice 3 |
| **G12** | Data penerimaan terkunci setelah disimpan. Tidak ada edit biasa. Koreksi hanya oleh Admin lewat mekanisme khusus; alasan wajib; nilai lama tersimpan di riwayat perubahan. Foto awal tidak dihapus/diganti; foto tambahan boleh. | — | 3.2.5 |

Catatan G1 (rumusan hak akses): frasa draf sebelumnya "akun Teknisi yang punya akses ke pesanan
itu" diperjelas memakai D5 dan AR-4 yang sudah FINAL — Admin hanya pesanan cabangnya; akun Teknisi
hanya pesanan dengan penugasan aktif di cabangnya. Ini penyelarasan rumusan, bukan keputusan baru;
G1b tetap OPEN.

Catatan G1 (log dan audit): larangan "log, notifikasi, riwayat aktivitas" berlaku untuk **nilai rahasia**. Kebutuhan
SRS §16.12 "setiap akses dicatat tanpa nilai" tetap berlaku sebagai **audit keamanan** yang terpisah
dari riwayat aktivitas yang terlihat pengguna (§2.6; rancangan = TS-3 OPEN). Ini penjelasan
pemisahan, bukan perubahan G1.

### 1.1a Keputusan pemilik 1 Desember 2026 (blocker 3.2.3)

Semua dipilih pemilik sesuai rekomendasi [R] sebelumnya, ditinjau satu per satu.

| ID | Keputusan | Slice |
|---|---|---|
| **G2** | Periode `YYMM` nomor nota dihitung dengan zona `Asia/Jakarta` di `OrderNumberGenerator`; `app.timezone` tetap UTC. | 3.2.3 |
| **G6** | Kelengkapan dan kondisi fisik: teks bebas, **wajib**. | 3.2.3, 3.2.4 |
| **G8** | Nama kontak alternatif disimpan, opsional, hanya boleh diisi bila nomor alternatif diisi. | 3.2.3, 3.2.4 |
| **G1a** | Metode akses perangkat (field non-rahasia): `tidak_perlu`, `dibuka_pelanggan`, `tidak_bersedia`, `pin`, `password`, `pola`. Nilai rahasia hanya untuk `pin`/`password`/`pola`. | 3.2.3, 3.2.4 |
| **TS-1** | Pola = urutan titik grid 3×3 (1–9) sebagai teks, mis. `1-5-9-6`, dienkripsi sama dengan PIN. Tanpa gambar. | 3.2.3 |
| **TS-2** | Opsi **TS-2-B**: tabel terpisah `order_device_accesses`, kunci khusus `DEVICE_SECRET_KEY` terpisah dari `APP_KEY` dan tidak ikut backup DB, `$hidden`, `dontFlash`; hapus = ciphertext NULL + `cleared_at`. Konsekuensi diterima: backup DB **+** kunci dapat membaca nilai lama selama retensi backup; UI/dokumen tidak menyebut "terhapus permanen". | 3.2.3, 3.2.6 |
| **T5** | `order_priority_changes`, `order_corrections`, `order_device_accesses` didaftarkan milik `Orders` di `TABLE_OWNERS`. | 3.2.3 |

### 1.1b Keputusan pemilik 1 Desember 2026 (blocker 3.2.5)

Dipilih pemilik sesuai rekomendasi [R], ditinjau satu per satu.

| ID | Keputusan | Slice |
|---|---|---|
| **O5** | Foto tahap `penerimaan`: maks 5 per unggahan; total (awal + tambahan) maks **15** per pesanan. | 3.2.5 |
| **G12a** | Field yang boleh dikoreksi: merek, model, keluhan, kelengkapan, kondisi fisik, ~~kebutuhan awal~~ (dihapus, CR-UJI-1), kategori, mode layanan, nomor/nama alternatif. **Tidak boleh:** nomor nota, cabang, foto awal, nilai akses (alur sendiri), status, prioritas (alur sendiri), profil pelanggan. | 3.2.5 |
| **G14a** | Foto tambahan di 3.2: **Admin saja**, tahap `penerimaan`, `is_initial = false`. Tahap diagnosis/proses/setelah di slicenya. | 3.2.5 |
| **TS-3** | Tabel `audit_logs` (milik `Support`, `branch_id` nullable): akun & role pelaku, aksi, `order_id`, `branch_id`, waktu; **tanpa** nilai rahasia, tanpa IP/perangkat. Tidak tampil di timeline pesanan; dibaca Admin cabang (Owner kelak). Akun Teknisi bersama dicatat sebagai akun, bukan individu (D8). | 3.2.5 |

### 1.1c Keputusan pemilik 2 Desember 2026 (blocker 3.2.6)

| ID | Keputusan | Slice |
|---|---|---|
| **O8** | Penugasan aktif **ditutup otomatis** saat pesanan dibatalkan, dalam transaksi yang sama (`end_reason = pesanan_dibatalkan`). | 3.2.6 |
| **PRIO-1a** | Prioritas **tidak boleh** diubah saat pesanan `selesai`/`dibatalkan`: ditolak dengan pesan jelas, histori tidak ditulis. | 3.2.6 |

### 1.1d Keputusan pemilik 2 Desember 2026 (blocker 3.2.7)

| ID | Keputusan | Slice |
|---|---|---|
| **G1b** | Setelah penugasan berakhir (diganti, pesanan dibatalkan, atau kelak selesai), akun Teknisi **masih boleh membuka detail pesanan itu secara baca-saja** (perangkat, kebutuhan awal, keluhan, kelengkapan, kondisi fisik, status, tanggal mulai/berakhir penugasan, alasan berakhir). **Ditutup:** foto, nilai PIN/password/pola, dan data pelanggan (nama, WA, nomor/nama alternatif). Selama penugasan aktif aturan G1/D5 tetap (detail + foto + nilai akses). | 3.2.7 |

### 1.2 Keputusan arsitektur FINAL

| ID | Keputusan |
|---|---|
| **D10 / AR-1** | Riwayat servis dimiliki modul **Orders**. |
| **AR-2** | Customers tidak bergantung ke Orders (kode PHP maupun view). Orders → Customers satu arah (`ModuleDependencyTest`: `'Orders' => ['Customers', 'Users']`, `'Customers' => []`). |
| **AR-3** | Kategori layanan global. Pesanan, penugasan, foto, dan data pesanan terisolasi per cabang; tidak dapat diakses lintas cabang. |
| **AR-4** | Teknisi hanya mengakses pesanan dengan penugasan aktif di cabangnya. |

### 1.3 Persetujuan teknis

| ID | Isi | Status | Slice |
|---|---|---|---|
| **T1** | Tambah `order_number_sequences` ke `BRANCH_SCOPED_TABLES` di `tests/Unit/Architecture/BranchIsolationArchitectureTest.php`. | **KEPUTUSAN DISETUJUI** · DIIMPLEMENTASIKAN di 3.2.3 | 3.2.3 |
| **T2** | Daftarkan `'service_categories' => 'Orders'` di `TABLE_OWNERS` pada `tests/Unit/Architecture/ModuleDependencyTest.php`. | **KEPUTUSAN DISETUJUI** · DIIMPLEMENTASIKAN di 3.2.2 (`2a44ac5`) | 3.2.2 |
| **T3** | Daftarkan `OrdersServiceProvider` di `bootstrap/providers.php`. Tempat `Gate::policy`, `View::composer`, dan jadwal command. | **DISETUJUI** pemilik proyek. Provider didaftarkan di 3.2.2 (`2a44ac5`). View Composer diterapkan sesuai kebutuhan (3.2.2: tautan navigasi Orders untuk layout Customers, AR-2; 3.2.5: `customerDetailLinks`). `Gate::policy`/`OrderPolicy` ditambahkan pada slice yang membutuhkan (3.2.6). Scheduler diterapkan pada tahap yang sesuai; command terjadwal tetap butuh T4. | 3.2.2 |
| T4 | Command terjadwal `orders:prune-orphan-photos` (butuh scheduler di server, terkait OD-27). | **DISETUJUI** 2 Des 2026 (opsi 1): command + jadwal harian **03:00 WIB** (`withoutOverlapping`, `onOneServer`) di `OrdersServiceProvider`. Jadwal hanya jalan bila server menjalankan cron `* * * * * php artisan schedule:run` (OD-27, fase deployment). | 3.2.8 |
| T5 | Daftarkan tabel baru hasil keputusan 16 November di `TABLE_OWNERS` sebagai milik `Orders`: `order_priority_changes` (PRIO-1), `order_corrections` (G12), dan `order_device_accesses` (TS-2 FINAL). **Tidak tercakup T2.** | **DISETUJUI** 1 Des 2026 · DIIMPLEMENTASIKAN di 3.2.3 | 3.2.3 |

Catatan penamaan: pada draft sebelumnya "T1" menggabungkan dua izin test arsitektur dan "T2"
berarti pendaftaran provider. Penamaan dirapikan: T1 dan T2 di atas persis sesuai persetujuan
16 November; provider menjadi T3, command terjadwal menjadi T4. Cakupan persetujuan tidak
diperluas. Pemeriksaan file (per 16 November, sebelum 3.2.2): `order_number_sequences` **sudah** ada
di `TABLE_OWNERS` (`ModuleDependencyTest.php:61`) tetapi **belum** di `BRANCH_SCOPED_TABLES`
(`BranchIsolationArchitectureTest.php:35-42`); saat itu `service_categories` belum ada di
`TABLE_OWNERS` (kini sudah, lihat status T2 di bawah).
Perubahan T1/T2 hanya menambah entri; tidak ada assertion yang dilemahkan atau dihapus. Status
T1: `order_number_sequences` ditambahkan ke `BRANCH_SCOPED_TABLES` di 3.2.3. Status T2: entri `service_categories`
**sudah ditambahkan** di `TABLE_OWNERS` pada 3.2.2 (tidak masuk `BRANCH_SCOPED_TABLES`), test lulus,
commit `2a44ac5`. Status T3: disetujui; `OrdersServiceProvider` terdaftar di `bootstrap/providers.php`.

### 1.4 SUPERSEDED

| Lama | Digantikan oleh | Catatan |
|---|---|---|
| **D3 / D15** — PIN/pola tidak disimpan; hanya status ketersediaan akses | **G1 (16 Nov)** | Keputusan baru sejalan dengan FR-ADM-ORD-03, §14.2.1, §16.12 SRS. |
| Rekomendasi G1 lama — empat nilai `device_access_status` (`tidak_perlu`/`dibuka_pelanggan`/`tidak_diberikan`/`diberikan_dicatat_manual`) | **G1 (16 Nov)** | Kolom `orders.device_access_status` dihapus dari rancangan. |
| OD-03 rekomendasi (a) `NS-YYMM-0001` satu urutan global | **D1** | — |
| Rekomendasi G10 lama — "tidak boleh lepas penugasan, hanya diganti" | **G10** (keputusan) | Pergantian teknisi di akun bersama tidak mengubah penugasan. |
| Rekomendasi G12 lama — "edit data penerimaan belum di 3.2" | **G12** (keputusan) | Mekanisme koreksi masuk 3.2.5. |
| Rekomendasi G14 lama — "tambah foto belum di 3.2" | **D2 / G14** (keputusan) | Masuk 3.2.5. |
| Rekomendasi G9 lama — "batal: tutup penugasan otomatis + alasan wajib" | **G11a** (alasan wajib) | Penutupan penugasan otomatis tetap **OPEN** (O8). |
| SRS §16.12 — hapus akses perangkat pesanan batal "setelah perangkat dikembalikan" | **G1** — dihapus saat status `dibatalkan` | Lihat §9 KS-4. |
| SRS §8 tabel 7 — prioritas di `order_assignments` | **D13 / PRIO-1** | CR-3.2-2 (dasar §16.18). |
| Label T1 (gabungan) dan T2 (provider) di draft sebelumnya | **T1, T2, T3, T4** (§1.3) | Hanya penamaan. |
| Label huruf tunggal A–O, OD-A/OD-B/OD-C, konflik K1–K8 | ID kanonik (§0) | Hanya penamaan; isi keputusan tetap. |
| Pernyataan TS-2 draf sebelumnya "hapus = set ciphertext NULL" sebagai penghapusan tuntas | Analisis TS-2 (§4.9) | NULL di DB **tidak** menghapus salinan di backup. TS-2 tetap OPEN. |
| `queue_position` di 3.2 | Ditunda | Belum dipakai UI; sisa §8 tabel 7. |

### 1.5 OPEN — belum diputuskan (rekomendasi bukan keputusan)

| ID | Pertanyaan | Slice | Rekomendasi [R] |
|---|---|---|---|
| **G2** — FINAL 1 Des 2026, lihat §1.1a | Zona waktu periode `YYMM` nomor nota (`config/app.php:68` = UTC). | 3.2.3 | Hitung periode dengan `Asia/Jakarta` di generator; `app.timezone` tidak diubah. |
| **G3a** | Batas panjang nomor HP. **Yang dipakai saat ini (berdasar keputusan/standar yang sudah ada, bukan aturan baru):** minimum 8 digit bentuk `08…` (batas Fase 3.1, `MIN_PHONE_DIGITS = 8`); maksimum 14 digit bentuk `08…` (ITU-T E.164: maks 15 digit termasuk kode negara `62`). Pertanyaan: perlu diperketat sesuai panjang nomor seluler Indonesia? | 3.2.1 (tidak memblokir; hanya mengubah konstanta + test bila diputuskan) | Batas saat ini longgar di sisi minimum (nomor seluler yang beredar umumnya lebih panjang dari 8 digit). Pengetatan **hanya** bila ada dasar resmi rencana penomoran seluler Indonesia dan persetujuan pemilik; sampai itu, pertahankan 8–14. |
| **G6** — FINAL 1 Des 2026, lihat §1.1a | Kelengkapan dan kondisi fisik wajib atau opsional? | 3.2.3 | Teks bebas, wajib (FR-ADM-ORD-02 menyebut keduanya di form). |
| **G8** — FINAL 1 Des 2026, lihat §1.1a | Simpan nama kontak alternatif? | 3.2.3 | Ya, opsional, hanya bila nomor alternatif diisi (sejalan rekomendasi OD-12). |
| **O5** — FINAL 1 Des 2026, lihat §1.1b | Batas total foto per pesanan setelah foto tambahan. | 3.2.5 | Maks 5 per unggahan; total foto tahap penerimaan (awal + tambahan) maks 15. |
| **O6** | Aturan pembatalan untuk pesanan yang tidak memakai sparepart (setelah perbaikan dimulai). | Slice 5/6 | Admin mencatat alasan + hasil pemeriksaan teknisi bahwa perangkat dapat dikembalikan aman (§16.10 butir 3–5), tanpa field kondisi sparepart. |
| **O7** | Kebijakan refund bila batal setelah pemeriksaan. | Slice 6 | Ikuti §16.10: tanpa rumus otomatis, refund manual transaksi terpisah; §14.3.6 refund DP penuh tetap berlaku untuk penolakan sebelum perbaikan. |
| **O8** — FINAL 2 Des 2026, lihat §1.1c | Penugasan aktif ditutup otomatis saat pesanan dibatalkan? | 3.2.6 | Ya, dalam transaksi yang sama (`end_reason = pesanan_dibatalkan`). |
| **G1a** — FINAL 1 Des 2026, lihat §1.1a | Pilihan metode akses SRS §14.2.1 (tidak memerlukan akses / dibuka pelanggan sendiri / PIN / password / pola) dan pencatatan "pelanggan tidak bersedia" (§16.12) tetap ada? Keputusan G1 menghapus "empat pilihan status" rancangan lama, bukan pilihan metode SRS. | 3.2.3 | Pertahankan pilihan metode SRS sebagai field non-rahasia (`tidak_perlu`, `dibuka_pelanggan`, `tidak_bersedia`, `pin`, `password`, `pola`); nilai rahasia hanya untuk `pin`/`password`/`pola`. |
| **G1b** — FINAL 2 Des 2026 (opsi detail baca-saja), lihat §1.1d | Setelah penugasan berakhir, apa yang masih boleh diakses akun Teknisi: detail pesanan, foto, nilai akses, dan isi entri riwayat penugasan? (rinci §2.11) | 3.2.7 | Detail, foto, dan nilai rahasia **hanya selama penugasan aktif**. Setelah berakhir: detail dan nilai rahasia ditutup (404), foto ditutup. Riwayat penugasan hanya informasi minimum (nomor nota, merek/model, tanggal mulai/berakhir, alasan berakhir, status pesanan saat ini) tanpa data pelanggan, foto, atau nilai rahasia. |
| **PRIO-1a** — FINAL 2 Des 2026, lihat §1.1c | Prioritas boleh diubah setelah pesanan `selesai` atau `dibatalkan`? | 3.2.6 | Tidak: tolak dengan pesan jelas, histori tidak ditulis. Alasan: prioritas hanya mengatur urutan antrean; pesanan terminal tidak ada di antrean, jadi perubahan tidak berdampak dan hanya menambah histori yang membingungkan. Dampak ke 3.2.6: hanya **perilaku dan pengujian perubahan prioritas pada status terminal** yang menunggu PRIO-1a. Bagian 3.2.6 lain (penugasan, transisi status, histori prioritas pada status aktif, batal dengan alasan, `OrderPolicy`) boleh dikerjakan bila dependency lain sudah selesai. 3.2.6 **tidak boleh dinyatakan selesai** sebelum PRIO-1a diputuskan dan perilakunya diuji. Bila [R] disetujui → `PriorityService` memeriksa status + test penolakan; bila pemilik memilih "boleh" → tanpa pemeriksaan status, histori tetap ditulis. |
| **G12a** — FINAL 1 Des 2026, lihat §1.1b | Field penerimaan yang boleh dikoreksi. | 3.2.5 | Merek, model, keluhan, kelengkapan, kondisi fisik, kebutuhan awal, kategori, mode layanan, nomor/nama alternatif. Bukan: nomor nota, cabang, foto awal, nilai akses (punya alur sendiri), status, prioritas (alur sendiri). Ganti profil pelanggan → OPEN terpisah bila dibutuhkan. |
| **G14a** — FINAL 1 Des 2026, lihat §1.1b | Siapa yang boleh menambah foto tambahan di 3.2, dan tahapnya? | 3.2.5 | Admin saja, tahap `penerimaan` (`is_initial = false`). Tahap diagnosis/proses/setelah di slicenya masing-masing. |
| **TS-1** — FINAL 1 Des 2026, lihat §1.1a | Representasi pola kunci (§14.2.1 "digambar", §16.12 "foto/pola terlindungi"). | 3.2.3 | Simpan urutan titik grid 3×3 sebagai teks (mis. `1-5-9-6`), dienkripsi sama dengan PIN. Tidak menyimpan gambar. |
| **TS-2** — FINAL 1 Des 2026, lihat §1.1a | Penyimpanan ciphertext, pengelolaan kunci, retensi backup, dan penghapusan rahasia secara aman. Analisis lengkap §4.9. | 3.2.3 | Tabel terpisah `order_device_accesses`; kunci khusus terpisah dari `APP_KEY`; **kunci per data** (opsi TS-2-C, §4.9) disimpan di luar backup database jangka panjang sehingga penghapusan = hapus kunci data + kosongkan ciphertext (*cryptographic erasure*). Tanpa opsi TS-2-C/TS-2-D, salinan ciphertext tetap dapat dibaca dari backup selama kunci masih ada dan backup belum kedaluwarsa. Butuh keputusan pemilik atas konsekuensinya (§4.9). |
| **TS-3** — FINAL 1 Des 2026, lihat §1.1b | Audit keamanan aksi terhadap nilai akses (lihat/ubah/hapus) **tanpa** nilai rahasia (§16.12), terpisah dari riwayat aktivitas yang terlihat pengguna. Tabel audit belum ada. | 3.2.5 | `audit_logs` minimal (sudah terdaftar milik `Support` di `TABLE_OWNERS`, `branch_id` nullable per ADR §7.1). Kolom: akun/role pelaku, aksi, `order_id`, `branch_id`, waktu; **tanpa** nilai rahasia, tanpa IP/perangkat kecuali disetujui. Tidak tampil di timeline/riwayat pesanan; hanya dibaca Admin cabang (Owner kelak). Mencatat akun Teknisi bersama, **bukan** identitas individual (D8). |

---

## 2. Business Specification

### 2.1 Alur pesanan

| # | Langkah | Sumber | Slice |
|---|---|---|---|
| 1 | Admin mencatat perangkat yang datang ke toko | FR-ADM-ORD-01, §3 (Blk 1) | 3.2.4 |
| 2 | Admin memasukkan WA → normalisasi `+62` → sistem menampilkan **semua** profil dengan nomor itu beserta ringkasan pesanan di cabang ini | FR-ADM-ORD-08, AT-03; D9, N2, H1, RP-1/RP-2 | 3.2.4 |
| 3 | Admin memilih profil, atau membuat profil baru; nomor sudah dipakai → peringatan + konfirmasi wajib | N1, H3 | 3.2.4 |
| 4 | Profil lama dipilih → 10 riwayat terbaru cabang ini + "Lihat Semua Riwayat" | N3, H1, H2 | 3.2.4 |
| 5 | Isi perangkat, ~~kebutuhan awal (wajib)~~, kategori (opsional), keluhan, kelengkapan, kondisi fisik (G6), mode layanan (**wajib**), prioritas (default Normal), akses perangkat (G1, G1a), nomor alternatif (opsional, G8), foto **0–5 opsional** **Diubah CR-UJI-1–3 (10 Des 2026, OPEN-DECISIONS bagian G).** | FR-ADM-ORD-02/03, §14.2.1, §14.2.6, §16.4 | 3.2.4 |
| 6 | Simpan → nomor nota, status `baru_dicatat`, riwayat status, foto awal; submit ulang tidak membuat pesanan ganda | FR-ADM-ORD-04, §9.1, §16.15; D1 | 3.2.4 |
| 7 | Penugasan teknisi (boleh menyusul) | §3, FR-TEK-ANT-04/05; D14 | 3.2.6 |
| 8 | ~~Admin ubah ke `dalam_pemeriksaan`~~ Otomatis saat Mulai Diagnosis (syarat penugasan aktif) **Diubah CR-UJI-5 (10 Des 2026, OPEN-DECISIONS bagian G).** | D11, D14 | 3.2.6 |
| 9 | Setelah tersimpan: data terkunci; koreksi khusus Admin dengan alasan; foto tambahan boleh | G12, D2, G14 | 3.2.5 |
| 10 | Diagnosis → penawaran → keputusan pelanggan → perbaikan → siap diambil → bayar + serah terima → selesai | §6.3, §16.5–§16.7, §9.1; G11b | Slice 3/5/6 |

### 2.2 Status pesanan (§7.1, Blk 1; dilengkapi D11, D14, G11a)

| Dari → Ke | Syarat | Aktor | Dibuat di |
|---|---|---|---|
| (baru) → `baru_dicatat` | Pesanan dibuat | Admin | 3.2.4 |
| `baru_dicatat` → `dalam_pemeriksaan` | Penugasan aktif | Admin | 3.2.6 |
| `baru_dicatat` / `dalam_pemeriksaan` → `dibatalkan` | Sebelum perbaikan (§16.10 butir 2); alasan wajib (G11a, FR-ADM-STS-09) | Admin | 3.2.6 |
| `dalam_pemeriksaan` → `menunggu_persetujuan` | Penawaran disampaikan (§16.5); hanya lewat `QuoteWorkflow` (`transitionByQuote`) | Admin | Slice 3B ✔ |
| `menunggu_persetujuan` → `dalam_perbaikan` / `dibatalkan` | Keputusan pelanggan tercatat (§9.1, FR-ADM-STS-09); tolak = alasan wajib; hanya lewat `QuoteWorkflow` | Admin | Slice 3B ✔ |
| `dalam_perbaikan` → `menunggu_persetujuan` / `siap_diambil` | Revisi lingkup (§16.6) / pekerjaan teknis selesai | Admin | Slice 5 |
| `dalam_perbaikan` → `dibatalkan` | Aturan G11a (§2.10): alasan + kondisi sparepart setelah uji coba, dikonfirmasi bersama teknisi; boleh hanya bila sparepart masih utuh, layak digunakan kembali, dan dapat dikembalikan; pembatalan berdasarkan kondisi sparepart ditolak bila sparepart rusak / sudah digunakan secara permanen / tidak dapat dikembalikan / tidak dapat digunakan kembali. Uji coba ≠ penggunaan permanen. Pesanan tanpa sparepart = O6 (OPEN) | Admin | Slice 5/6 |
| `siap_diambil` → `selesai` | Lunas + serah terima (§9.1, FR-ADM-STS-11) | Sistem/Admin | Slice 6 |

- `selesai` dan `dibatalkan` terminal. Masuk status terminal → nilai akses perangkat dihapus
  dalam transaksi yang sama (G1).
- Teknisi tidak mengubah status pesanan (D11/D14). Semua transisi lewat `StatusTransitionService` +
  `order_status_histories` (§9.1).
- Status diagnosis (G11b) adalah dimensi terpisah (§7.3), dibuat di Slice 3. Detail transisi antar
  enam status diagnosis disusun di spesifikasi Slice 3 berdasarkan aturan G11b.

### 2.3 Prioritas (D13, PRIO-1, PRIO-1a)

- `orders.priority` ∈ {`normal`, `tinggi`}, default `normal`. Hanya Admin (FINAL).
- Perubahan prioritas setelah `selesai`/`dibatalkan` = **PRIO-1a OPEN** (rekomendasi [R]: ditolak).
  Bukan keputusan FINAL.
- Setiap perubahan → baris `order_priority_changes` (lama, baru, pengguna, waktu) dalam transaksi
  yang sama.
- Prioritas tidak berubah saat penugasan diganti.
- **CR terhadap §8 tabel 7** ("order_assignments | Penugasan teknisi, prioritas, posisi antrean…").
  Dasar: §16.18 mengizinkan perubahan rancangan 22 tabel dengan alasan. Alasan: prioritas adalah
  sifat pesanan; bila disimpan di penugasan, nilai hilang setiap penugasan diganti.

### 2.4 Pelanggan, riwayat, mode layanan

- Profil global; satu nomor boleh banyak profil; tanpa unique; tanpa penggabungan otomatis (D9, N1).
- Peringatan + konfirmasi H3 berlaku di **semua** jalur pembuatan profil (form pesanan dan
  `admin.pelanggan.create`) dan pada **edit** profil 3.1 bila nomor diganti ke nomor yang sudah
  dipakai profil lain (H3a). Nomor tidak berubah saat edit → tanpa konfirmasi.
- Riwayat dan ringkasan per `customer_id`, hanya cabang login (H1). Form: 10 terbaru; halaman
  "Lihat Semua" berpaginasi (H2). Detail pesanan cabang lain → 404.
- Mode layanan `ditunggu` / `ditinggal` ~~/ kosong~~ (wajib); tidak memicu transisi dan bukan prioritas (N4, §16.4). **Diubah CR-UJI-2 (10 Des 2026, OPEN-DECISIONS bagian G).** Ditunggu membuka jalur keputusan langsung di toko (CR-UJI-6).

### 2.5 Ringkasan riwayat pelanggan (RP-1, RP-2)

| Angka | Definisi (per `customer_id`, hanya cabang login) |
|---|---|
| Total pesanan | Semua pesanan, termasuk `dibatalkan` |
| Berjalan | Status selain `selesai` dan `dibatalkan` (sejalan FR-ADM-CUS-03/05) |
| Selesai | Status `selesai` (di 3.2 selalu 0; `selesai` baru tercapai di Slice 6) |
| Dibatalkan | Status `dibatalkan` |
| Pesanan terakhir | `max(created_at)`, status apa pun, label "Pesanan terakhir" |

Contoh kartu: "5 pesanan (Berjalan 1 · Selesai 3 · Batal 1) · Pesanan terakhir 12 Nov 2026".
Profil tanpa pesanan di cabang ini: 0 dan "—".

### 2.6 Akses perangkat (G1)

- Disimpan pada pesanan (tabel 1:1 milik Orders), **tidak** pada `customers`.
- Ciphertext saja di database. Nilai tidak dikirim di HTML awal; ditampilkan setelah pengguna
  berwenang menekan ikon mata (§14.2.1) lewat request terpisah dengan `Cache-Control: no-store` [R].
- Boleh melihat (G1, D5, AR-4): Admin hanya untuk pesanan di cabangnya; akun Teknisi hanya bila
  mempunyai penugasan aktif pada pesanan itu di cabangnya. Setelah penugasan berakhir nilai ditutup
  (G1b FINAL, §2.11). Selain itu 404.
- Dihapus saat `selesai` atau `dibatalkan`, di transaksi transisi status. Batas penghapusan dari
  backup: §4.9 (TS-2 OPEN).
- Pola kunci = TS-1. Kunci, penyimpanan, backup = TS-2.

Dua hal berbeda, jangan dicampur:

| | **Nilai rahasia** (PIN/password/pola) | **Peristiwa akses** (siapa melihat/mengubah/menghapus, kapan) |
|---|---|---|
| Dasar | G1 FINAL; §16.12 | §16.12 "setiap akses dicatat tanpa nilai" — tetap berlaku |
| Disimpan di | Hanya `order_device_accesses` (ciphertext) | Audit keamanan (`audit_logs`, rancangan = **TS-3 OPEN**) |
| Boleh muncul di log aplikasi/error | ❌ | ❌ (log aplikasi bukan tempat audit) |
| Boleh di audit keamanan | ❌ | ✅ tanpa nilai: akun/role, aksi, `order_id`, `branch_id`, waktu |
| Boleh di riwayat aktivitas yang terlihat pengguna (riwayat status, riwayat koreksi, timeline pesanan, riwayat foto) | ❌ | ❌ [R] — audit keamanan tidak ditampilkan di timeline pesanan |
| Notifikasi, tracking publik, session flash (`old()`), serialisasi model/JSON, payload queue | ❌ | ❌ |
| Pembaca | Admin cabang pesanan; akun Teknisi dengan penugasan aktif pada pesanan itu di cabangnya (setelah berakhir ditutup, G1b) | [R] Admin cabang (Owner kelak); bukan Teknisi |

- Audit keamanan mencatat **akun** Teknisi bersama, bukan identitas individual (D8); UI audit tidak
  boleh menyiratkan "Teknisi A melihat".
- Selama TS-3 belum disetujui, implementasi tidak membuat tabel audit; kebutuhan §16.12 tetap
  tercatat sebagai pemblokir 3.2.5.

### 2.7 Data penerimaan terkunci dan koreksi (G12)

- Tidak ada route update biasa untuk data penerimaan.
- Koreksi: Admin cabang pesanan; alasan wajib; satu baris `order_corrections` per field berubah
  dengan nilai lama dan baru; dalam satu transaksi dengan perubahan. Field yang boleh = G12a.
- Nilai akses perangkat tidak lewat mekanisme ini dan tidak pernah masuk riwayat koreksi.

### 2.8 Foto (D2, G14)

- Foto awal: disimpan dalam transaksi penerimaan, `is_initial = true`, tahap `penerimaan`.
  Tidak ada route hapus/ganti; model menolak update/delete [R].
- Foto tambahan: setelah pesanan dibuat, `is_initial = false`; aturan file sama (JPG/JPEG/PNG,
  ≤ 5 MB). Batas total = O5; pengunggah dan tahap = G14a.
- Riwayat foto menampilkan label "Foto awal" / "Foto tambahan", pengunggah, waktu (§14.2.6).

### 2.9 Pergantian teknisi di akun bersama (G10, D8)

- Penugasan tetap ke akun Teknisi bersama; tidak diganti saat orang berbeda melanjutkan.
- UI dan laporan **tidak** menampilkan klaim "dikerjakan oleh Teknisi A/B".
- Catatan progres append-only dibuat bersama diagnosis (Slice 3) dan perbaikan (Slice 5). Fase 3.2
  belum memiliki catatan progres.

### 2.10 Pembatalan berbasis kondisi sparepart (G11a)

| Kondisi sparepart setelah uji coba | Pembatalan karena alasan tersebut | Dasar |
|---|---|---|
| Belum diuji / tidak ada sparepart yang dipasang | Ikut aturan status (§2.2); di 3.2 hanya batal sebelum perbaikan | §16.10 butir 2 |
| Diuji coba, masih **utuh**, **layak digunakan kembali**, **dan** **dapat dikembalikan** | ✅ boleh (mis. sparepart tidak menyelesaikan masalah, harga tidak disepakati) | G11a FINAL |
| **Rusak** | ❌ tidak boleh berdasarkan alasan tersebut | G11a FINAL |
| **Sudah digunakan secara permanen** (terpasang permanen, bukan uji coba) | ❌ tidak boleh berdasarkan alasan tersebut | G11a FINAL |
| **Tidak dapat dikembalikan** | ❌ tidak boleh berdasarkan alasan tersebut | G11a FINAL |
| **Tidak dapat digunakan kembali** | ❌ tidak boleh berdasarkan alasan tersebut | G11a FINAL |
| Pesanan tidak memakai sparepart (setelah perbaikan dimulai) | **O6 OPEN** — tidak diatur G11a | O6 |

- Uji coba ≠ penggunaan permanen. Sparepart yang hanya diuji tidak otomatis menghalangi
  pembatalan.
- Ketiga syarat "boleh" harus terpenuhi bersamaan, dan hanya berlaku untuk pembatalan yang
  **didasarkan pada kondisi sparepart**. Pembatalan sebelum perbaikan (3.2) dan pesanan tanpa
  sparepart (O6) tidak diatur oleh tiga syarat ini.
- "Tidak boleh berdasarkan alasan tersebut" berarti kondisi sparepart itu tidak dapat dijadikan
  dasar pembatalan; jalur penyelesaian lain (mis. pembayaran sparepart, refund) mengikuti §16.10 dan
  O7 (OPEN) di Slice 6 — tidak diputuskan di sini.
- Admin mencatat alasan + kondisi sparepart hasil uji; kondisi dikonfirmasi bersama teknisi (akun
  bersama, D8). Riwayat tetap; status `dibatalkan` terminal.
- Cakupan 3.2 hanya batal dari `baru_dicatat`/`dalam_pemeriksaan` (AC-12). Kriteria G11a untuk
  `dalam_perbaikan` dicatat sebagai AC-56 dan diuji di Slice 5/6.

### 2.11 Akses akun Teknisi menurut penugasan (D5, AR-4, G1, G1b)

FINAL: Admin hanya mengakses pesanan di cabangnya (AR-3, H1); akun Teknisi hanya mengakses pesanan
yang mempunyai **penugasan aktif** di cabangnya (AR-4, D5); nilai rahasia hanya untuk Admin cabang
pesanan dan akun Teknisi dengan penugasan aktif pada pesanan itu (G1); riwayat penugasan lama ada dan baca-saja
(D5). G1b FINAL 2 Des 2026 (§1.1d): setelah penugasan berakhir detail tetap terbuka baca-saja;
foto, nilai rahasia, dan data pelanggan ditutup.

| Data | Penugasan aktif | Penugasan berakhir (riwayat) | Tidak pernah ditugaskan / cabang lain |
|---|---|---|---|
| Muncul di antrean | ✅ (FINAL) | ❌ | ❌ |
| Detail pesanan | ✅ baca-saja + data pelanggan (FINAL) | ✅ baca-saja tanpa data pelanggan (G1b) | 404 |
| Foto | ✅ (FINAL) | ❌ 404 (G1b) | 404 |
| Nilai PIN/password/pola | ✅ bila status belum terminal (FINAL G1) | ❌ 404 (G1b) | 404 |
| Entri riwayat penugasan | — | ✅ ada, baca-saja (FINAL D5, G1b): nomor nota, merek/model, tanggal mulai/berakhir, alasan berakhir, status pesanan saat ini; tanpa nama/WA pelanggan, foto, catatan internal, atau nilai rahasia | — |

- Akun Teknisi dipakai bersama (D8): riwayat adalah milik **akun** Teknisi di cabang itu, bukan milik
  orang tertentu. Semua orang yang login dengan akun itu melihat riwayat yang sama; UI tidak boleh
  menyebut "riwayat Anda" seolah individual.
- Diimplementasikan di 3.2.7 (`TechnicianOrderAccessTest`).

---

## 3. Database Design

Semua tabel baru milik Orders. FK `ON DELETE RESTRICT`. Tidak ada hapus fisik data transaksi
(§9.1). Pengecualian: nilai rahasia akses perangkat dikosongkan (bukan baris dihapus).

| Tabel | Kolom | Constraint / index | Cabang |
|---|---|---|---|
| `service_categories` | `name` varchar(100), `is_active`, timestamps | `UNIQUE(name)` (lihat catatan collation di bawah) | Global (T2) |
| `order_number_sequences` | `branch_id`, `period` char(4), `last_number` unsigned int | `UNIQUE(branch_id, period)` | `BelongsToBranch` (T1) |
| `orders` | `branch_id`, `order_number` varchar(20), `customer_id`, `service_category_id` NULL, `initial_need` text, `device_brand`, `device_model`, `complaint` text, `accessories` text (G6), `physical_condition` text (G6), `service_mode` NULL, `priority` default `normal`, `alt_phone` NULL, `alt_contact_name` NULL (G8), `service_status` default `baru_dicatat`, `submission_token` char(36), `received_by`, timestamps | `UNIQUE(order_number)`, `UNIQUE(submission_token)`, index `(branch_id, service_status)`, `(branch_id, priority, created_at)`, `(customer_id, created_at)` | `BelongsToBranch` |
| `order_status_histories` | `order_id`, `from_status` NULL, `to_status`, `changed_by`, `note` NULL, `created_at` | index `(order_id, created_at)`; append-only | Ikut induk |
| `order_assignments` | `order_id`, `technician_id`, `assigned_by`, `note`, `started_at`, `ended_at` NULL, `ended_by` NULL, `end_reason` NULL, generated `active_order_id` | `UNIQUE(active_order_id)` (≤ 1 aktif) | Ikut induk |
| `order_photos` | `order_id`, `stage`, `is_initial` bool, `disk`, `path`, `mime`, `size_bytes`, `uploaded_by`, `created_at` | `UNIQUE(path)`, index `(order_id, stage)`; tanpa update/delete | Ikut induk |
| **`order_priority_changes`** (PRIO-1) | `order_id`, `from_priority`, `to_priority`, `changed_by`, `created_at` | index `(order_id, created_at)`; append-only | Ikut induk (T5) |
| **`order_corrections`** (G12) | `order_id`, `field` varchar(50), `old_value` text NULL, `new_value` text NULL, `reason` text, `corrected_by`, `created_at` | index `(order_id, created_at)`; append-only | Ikut induk (T5) |
| **`order_device_accesses`** (G1, usulan TS-2) | `order_id`, `method` (G1a), `secret` text NULL (ciphertext), `recorded_by`, `cleared_at` NULL, timestamps; kolom referensi kunci per data bila opsi TS-2-C (§4.9) disetujui | `UNIQUE(order_id)`; model `$hidden = ['secret']` | Ikut induk (T5) |

Catatan `service_categories.name` (3.2.2): keunikan nama mengikuti collation MySQL koneksi
(`config/database.php`, default `utf8mb4_unicode_ci`), yang **tidak membedakan huruf besar/kecil dan
aksen**. Akibatnya `Ganti Layar`, `ganti layar`, dan `GANTI LAYAR` dianggap sama; `Servis` dan `Sérvis`
juga dianggap sama. Rule validasi `unique` memakai query ke database sehingga perilakunya sama dengan
constraint. Spasi di awal/akhir dibuang dan spasi ganda dirapikan sebelum validasi. Nama kategori
nonaktif tetap terkunci (tidak boleh dibuat ulang). Bila dua Admin menyimpan nama sama bersamaan,
`UNIQUE` di database menjadi pengaman utama dan konflik dikembalikan sebagai error validasi (bukan
HTTP 500). Collation **tidak diubah**; mengubahnya butuh persetujuan pemilik.

Perubahan dibanding draft sebelumnya:
- **Dihapus:** `orders.device_access_status` (D3/D15 SUPERSEDED).
- **Ditambah:** `order_priority_changes`, `order_corrections`, `order_device_accesses`,
  `order_photos.is_initial`.
- `order_number_sequences.last_number` tanpa batas 9999; `order_number` varchar(20) cukup untuk
  `NS01-YYMM-` + ≥ 5 digit (G13).
- Tetap: prioritas di `orders`, `submission_token`, `queue_position` ditunda.

`customers`: struktur tidak berubah (global, tanpa `branch_id`, `phone` index bukan unique). Isi
`phone` dikonversi ke `+62` oleh migration data di 3.2.1.

```
customers (global) 1─N orders (branch) N─1 service_categories (global, opsional)
orders 1─N order_status_histories | order_assignments (≤1 aktif) | order_photos
       1─N order_priority_changes | order_corrections
       1─1 order_device_accesses
branches 1─N orders | order_number_sequences
```

---

## 4. Technical Architecture

### 4.1 Kepemilikan modul

Keputusan FINAL: AR-1, AR-2 (§1.2). Penempatan kelas di bawah adalah rancangan [R] yang memenuhi
AR-1/AR-2; nama kelas boleh berubah saat implementasi tanpa mengubah arah dependency.

- `Orders/Queries/CustomerServiceSummary` (agregat satu query untuk banyak kandidat) dan
  `Orders/Queries/CustomerServiceHistory` (10 terbaru + paginasi). Ter-scope cabang otomatis lewat
  `Order` (`BelongsToBranch`), tanpa `withoutGlobalScope`.
- `Orders/Controllers/CustomerServiceHistoryController` → `GET /admin/pelanggan/{customer}/riwayat`
  (`admin.pelanggan.riwayat`).
- Tautan riwayat di detail pelanggan disuntikkan dari Orders: `OrdersServiceProvider` mendaftarkan
  `View::composer('admin.pelanggan.detail', …)` yang mengisi `$customerDetailLinks`; view Customers
  hanya me-render `@foreach ($customerDetailLinks ?? [] as $link)` (T3, 3.2.5).
- Navigasi sidebar layout Customers (3.2.2, AR-2): tautan Pesanan, Update Status, dan Kategori
  Layanan disuntikkan `Orders/ViewComposers/CustomerLayoutNavigationComposer` (didaftarkan
  `OrdersServiceProvider`) ke `admin.pelanggan.layout` sebagai `$moduleNavLinks` (array generik per
  slot posisi: `after-dashboard`, `after-konsultasi`, `after-pelanggan`). View Customers tidak menyebut
  nama route/URL/kelas Orders; dijaga `tests/Feature/Customers/CustomerViewsOrdersIndependenceTest.php`.
- Aturan nomor WhatsApp (normalisasi, tampilan) ada di `App\Support\WhatsApp\WhatsAppNumber`, dipakai
  Customers dan Consultations. Customers memiliki `Customers/Queries/CustomersByPhone` (kandidat
  kecocokan persis `+62`, cek nomor sudah dipakai).
- `OrderPolicy` didaftarkan di `OrdersServiceProvider` (T3). Saat ini belum ada Policy di repo.

### 4.2 Nomor nota (§9.1, AT-02, D1, G13)

1. Di dalam transaksi penerimaan. 2. `period` = `YYMM` menurut G2. 3. `lockForUpdate` baris
`(branch, period)`; belum ada → buat; duplicate key → baca ulang dengan lock; tanpa
`insertOrIgnore` (dilarang `BranchScopedBuilder`). 4. `last_number + 1`, format
`{code}-{YYMM}-` + `str_pad(n, 4, '0', STR_PAD_LEFT)` (≥ 10000 tampil apa adanya). 5.
`UNIQUE(order_number)` pengaman terakhir. Nomor pesanan batal tidak dipakai ulang.

### 4.3 Urutan simpan dan pembersihan foto

Validasi penuh sebelum transaksi (jumlah, mime hasil deteksi server, ukuran). Lalu satu transaksi:
cek `submission_token` → profil (pilih/buat) → nomor nota → `Order::create` → riwayat
`null → baru_dicatat` → akses perangkat terenkripsi → tiap foto: `putFileAs("orders/{id}", uuid.ext)`,
gagal → exception, catat path ke `$stored`, insert baris → penugasan (bila diisi). `catch`:
hapus semua `$stored`, lempar ulang (DB rollback otomatis). Jaring pengaman:
`orders:prune-orphan-photos` (`--dry-run`, hanya file > 24 jam tanpa baris DB, log hanya jumlah) — T4 FINAL, harian 03:00 WIB.

### 4.4 Idempotensi (§16.15)

Token UUID di form; token sudah ada → redirect ke pesanan itu; submit bersamaan → tangkap
pelanggaran `UNIQUE(submission_token)`, bersihkan file, redirect. Tombol dinonaktifkan saat submit.
Duplikasi bisnis (form baru, isi sama) tidak dicegah otomatis.

### 4.5 Normalisasi WA dan migrasi data 3.1

Input `08…`/`62…`/`+62…` yang diikuti angka `8` → `+628…`; tampilan `08…`; nomor tanpa awalan
Indonesia, luar negeri, dan telepon tetap ditolak (G3); batas panjang 8–14 digit bentuk `08…` (G3a OPEN). Kandidat: kecocokan
persis. Pencarian halaman Pelanggan: sebagian, awalan `0` → `62`. Migration data: gagal-tertutup
bila ada nomor tak terkonversi (hanya jumlah yang ditampilkan), hanya kolom `phone` per primary key
tanpa mengubah `updated_at`, `down()` no-op terdokumentasi.

### 4.6 Rahasia akses perangkat

- Enkripsi yang dapat dibaca ulang (§16.12), bukan hash. Kunci: TS-2.
- Nama field rahasia didaftarkan di `dontFlash` handler exception agar tidak tersimpan di session
  saat validasi gagal; tidak pernah di `$fillable` massal tanpa filter; `$hidden` di model.
- Penghapusan di `StatusTransitionService` saat masuk `selesai`/`dibatalkan`.
- Koreksi nilai (bila pelanggan mengganti PIN) [R]: aksi terpisah Admin, nilai lama ditimpa,
  tanpa entri di riwayat aktivitas yang terlihat pengguna; peristiwanya hanya masuk audit keamanan
  tanpa nilai (TS-3, §2.6).

### 4.7 Isolasi cabang

`Order`, `OrderNumberSequence` memakai `BelongsToBranch`; model anak hanya lewat `{order}` yang
ter-scope; penugasan hanya ke teknisi aktif cabang yang sama; `branch_id` tidak dari input.

### 4.8 Struktur file

```
Orders/  Enums{ServiceStatus,Priority,ServiceMode,DeviceAccessMethod,PhotoStage}
         Models{Order*,OrderNumberSequence*,OrderStatusHistory,OrderAssignment,OrderPhoto,
                OrderPriorityChange,OrderCorrection,OrderDeviceAccess,ServiceCategory}
         Services{OrderNumberGenerator,OrderIntakeService,StatusTransitionService,
                  AssignmentService,PriorityService,OrderCorrectionService,
                  OrderPhotoStorage,DeviceAccessVault}
         Queries{CustomerServiceSummary,CustomerServiceHistory}
         Policies{OrderPolicy}  Requests{…}  Controllers{…}  OrdersServiceProvider
         Console{PruneOrphanOrderPhotos}
Support/WhatsApp/WhatsAppNumber (bersama), Customers/Queries/CustomersByPhone
Repairs/TechnicianQueueController, Diagnosis/WorkHistoryController → membaca Orders
(* = BelongsToBranch)
```

### 4.9 Analisis keamanan TS-2 — penyimpanan, kunci, backup, penghapusan (FINAL: TS-2-B)

Status: **FINAL 1 Desember 2026 — opsi TS-2-B dipilih** (§1.1a). Analisis di bawah dipertahankan sebagai
dasar keputusan; konsekuensi TS-2-B (salinan terbaca dari backup + kunci selama retensi) diterima pemilik.

**Fakta dasar**

1. Mengosongkan ciphertext di database (`secret = NULL`) hanya menghapus salinan **di database
   aktif**. Salinan di backup (§16.14: harian 30 hari, bulanan 12 bulan), snapshot server/VPS, replika,
   atau dump manual **tetap ada** sampai media itu kedaluwarsa atau dihapus.
2. Salinan ciphertext di backup aman hanya selama **kunci** yang membukanya tidak ikut bocor. Siapa pun
   yang memegang backup **dan** kunci dapat membaca nilai yang "sudah dihapus".
3. §16.12 meminta enkripsi yang **dapat dibaca kembali** — hash tidak memenuhi; aplikasi pasti
   memegang kunci saat berjalan.
4. Akun Teknisi bersama (D8) dan server tunggal V1 membatasi kontrol yang realistis.

**Aspek yang dianalisis**

| Aspek | Masalah | Catatan |
|---|---|---|
| Penyimpanan ciphertext | Ciphertext di `orders` ikut terbawa di setiap query/serialisasi | Tabel terpisah 1:1 + `$hidden` mengurangi kebocoran lewat aplikasi; tidak mengubah isi backup |
| Pengelolaan kunci | `APP_KEY` dipakai juga untuk session/cookie; ada di `.env` yang sering ikut tersalin; rotasi `APP_KEY` membuat ciphertext lama tak terbaca | Kunci khusus memisahkan risiko; tetap perlu lokasi simpan, cadangan kunci, prosedur rotasi |
| Retensi backup | Salinan ciphertext bertahan 30 hari s.d. 12 bulan setelah "dihapus" | Retensi ditetapkan §16.14 / OD-27; mengubahnya = keputusan pemilik |
| Penghapusan aman | NULL di DB ≠ terhapus dari backup | Butuh salah satu: kunci dihancurkan (*cryptographic erasure*), atau menerima jendela retensi |
| Enkripsi per data | Satu kunci untuk semua data → hapus satu data tidak bisa dengan menghancurkan kunci | Kunci acak per data (*envelope encryption*) memungkinkan penghapusan per pesanan |

**Opsi** (ID `TS-2-A`…`TS-2-E` hanya untuk opsi di bagian ini)

| Opsi | Cara | Efek pada penghapusan | Risiko / konsekuensi |
|---|---|---|---|
| TS-2-A | Cast `encrypted` Laravel dengan `APP_KEY`; hapus = NULL | Salinan di backup **dapat dibaca** selama `APP_KEY` sama dan backup ada | Paling sederhana. `APP_KEY` bocor = semua nilai (aktif dan di backup) terbuka. Rotasi `APP_KEY` memutus data aktif. |
| TS-2-B | Kunci khusus (mis. `DEVICE_SECRET_KEY`) terpisah dari `APP_KEY`, tidak disimpan di backup DB; hapus = NULL + `cleared_at` | Backup DB saja tidak cukup untuk membaca; backup **+** kunci → nilai terbaca selama retensi | Memisahkan risiko dari `APP_KEY`. Kunci hilang = semua nilai aktif hilang (Admin menanyakan ulang ke pelanggan). Tetap tidak ada penghapusan tuntas di backup. |
| TS-2-C | TS-2-B + **kunci acak per data** (DEK) yang dibungkus kunci utama; DEK disimpan di penyimpanan kunci terpisah yang **tidak** ikut backup jangka panjang; hapus = hapus DEK + NULL ciphertext | *Cryptographic erasure*: ciphertext di backup lama tidak dapat dibuka karena DEK sudah tidak ada | Penghapusan efektif per pesanan. Konsekuensi: restore dari backup → nilai akses pesanan aktif **tidak dapat dipulihkan** (Admin menanyakan ulang); penyimpanan kunci wajib dikecualikan dari **semua** backup/snapshot, termasuk snapshot VPS — bila hosting mem-snapshot seluruh disk, efek TS-2-C turun menjadi TS-2-B sampai snapshot kedaluwarsa. Kode lebih banyak; perlu test penghapusan. |
| TS-2-D | TS-2-B + **rotasi kunci berkala** (mis. kunci per bulan); kunci periode lama dihancurkan setelah semua pesanan periode itu terminal dan backup periode itu kedaluwarsa | Penghapusan per periode, bukan per pesanan | Lebih sederhana dari TS-2-C. Nilai tetap dapat dibaca dari backup sampai kunci periode dihancurkan. Pesanan lintas periode perlu re-enkripsi. Kesalahan prosedur = data aktif tak terbaca. |
| TS-2-E | Tabel rahasia dikecualikan dari backup | Tidak ada salinan di backup | Restore tidak konsisten; tetap rentan snapshot disk. Tidak direkomendasikan. |

**Rekomendasi [R]** — perlu persetujuan pemilik:

1. Minimum: **TS-2-B** (kunci khusus, tabel terpisah, `$hidden`, `dontFlash`).
2. Bila pemilik ingin "dihapus" berarti juga tidak terbaca dari backup: **TS-2-C**, dengan syarat penyimpanan
   kunci dikecualikan dari backup/snapshot dan pemilik menerima bahwa restore menghilangkan nilai akses
   pesanan aktif.
3. Bila TS-2-C dinilai terlalu kompleks untuk V1: **TS-2-B + TS-2-D**, dan dokumentasikan secara jujur bahwa salinan
   dapat dibaca dari backup hingga kunci periode dihancurkan.
4. Apa pun pilihannya, dokumen dan UI **tidak boleh** menyatakan nilai "terhapus permanen" bila hanya
   ciphertext di DB yang dikosongkan.

**Sisa risiko yang tidak hilang dengan opsi mana pun:** server aktif yang dibobol saat nilai masih
tersimpan; kunci yang terbaca dari memori/`.env` di server yang sama; orang yang melihat layar saat
nilai ditampilkan.

**Pertanyaan untuk pemilik (bagian dari TS-2):** (a) opsi TS-2-B, TS-2-C, atau TS-2-B + TS-2-D; (b) apakah hosting membuat
snapshot disk penuh dan berapa lama disimpan (terkait OD-27, §16.14); (c) apakah nilai akses pesanan
aktif boleh hilang saat restore.

---

## 5. Authorization Matrix

Semua route: `auth, auth.session, role:*, staff.branch`. Guest → login. Data cabang lain → 404.

| Aksi | Admin | Teknisi | Sumber |
|---|---|---|---|
| Cari kandidat pelanggan lewat WA | ✅ profil global, ringkasan cabang sendiri | ❌ 403 | FR-ADM-ORD-08; H1 |
| Lihat 10 riwayat / "Lihat Semua" | ✅ cabang sendiri | ❌ 403 | N3, H1, H2 |
| Buat pesanan / profil baru (konfirmasi H3) | ✅ | ❌ | FR-ADM-ORD-01; H3 |
| Edit profil dengan nomor yang sudah dipakai (konfirmasi H3a) | ✅ | ❌ | H3a |
| Daftar & detail pesanan | ✅ cabang sendiri | ❌ (lihat baris Teknisi) | ADR §4.5 |
| Edit biasa data penerimaan | ❌ (tidak ada) | ❌ | G12 |
| Koreksi data penerimaan (alasan wajib; field = G12a OPEN) | ✅ cabang sendiri | ❌ | G12 |
| Lihat foto | ✅ cabang sendiri | ✅ hanya dengan penugasan aktif pada pesanan itu di cabangnya; setelah berakhir 404 (G1b) | §14.2.6; D5; §2.11 |
| Tambah foto tambahan | Diizinkan oleh D2/G14; pengunggah di 3.2 = **G14a OPEN** (usulan [R]: Admin) | **G14a OPEN** (usulan [R]: tidak di 3.2) | D2, G14 |
| Hapus / ganti foto awal | ❌ | ❌ | D2 |
| Lihat nilai akses perangkat | ✅ hanya pesanan cabang sendiri, status belum terminal | ✅ hanya dengan penugasan aktif pada pesanan itu di cabangnya, status belum terminal; setelah berakhir 404 (G1b) | G1, D5, AR-4, §16.12 |
| Baca audit keamanan akses nilai (tanpa nilai) | **TS-3 OPEN** ([R] ✅ cabang sendiri) | ❌ [R] | §16.12; §2.6 |
| Ubah prioritas (+ histori) | ✅ selama belum terminal; pada `selesai`/`dibatalkan` = **PRIO-1a OPEN** ([R] ditolak) | ❌ | D13, PRIO-1, PRIO-1a |
| Tugaskan / tugaskan ulang | ✅ | ❌ | FR-TEK-ANT-04 |
| Ubah status (§2.2) | ✅ | ❌ | D11/D14, FR-ADM-STS-08 |
| Batalkan (alasan wajib) | ✅ | ❌ (konfirmasi kondisi sparepart bersama teknisi dicatat Admin) | G11a |
| CRUD kategori layanan | ✅ | ❌ | §14.4.1 |
| Antrean (penugasan aktif di cabangnya, urut prioritas lalu waktu dibuat) | — | ✅ | FR-TEK-ANT-01/12 |
| Detail pesanan yang ditugaskan | — | ✅ baca-saja; penugasan aktif: + data pelanggan, foto, nilai; setelah berakhir: baca-saja tanpa data pelanggan/foto/nilai (G1b) | FR-TEK-ANT-12; AR-4 |
| Riwayat penugasan selesai | — | ✅ daftar baca-saja (D5); isi entri informasi minimum (G1b, §2.11) | D5, §6.4 |
| Pesanan tanpa penugasan / cabang lain | 404 (cabang lain) | 404 | AT-04 |

---

## 6. Acceptance Criteria

| ID | Kriteria | Sumber | Slice |
|---|---|---|---|
| AC-01 | Nomor unik saat simpan bersamaan; reset bulanan; cabang kedua urutan sendiri | AT-02; D1 | 3.2.3 |
| AC-02 | Format `{kode}-{YYMM}-{0001}`, periode menurut G2 | D1 | 3.2.3 |
| AC-03 | Foto 0 / > 5 / format salah / > 5 MB → ditolak; tidak ada pesanan atau file tersisa | AT-23; D2 | 3.2.4 |
| AC-04 | Foto tidak bisa diakses guest, Teknisi tanpa penugasan, atau cabang lain | §14.2.6 | 3.2.5 |
| AC-05 | WA `08`/`62`/`+62` (diikuti `8`) tersimpan `+628…`, tampil `08`; cari `0812` menemukan profil; nomor tanpa awalan Indonesia, luar negeri, dan telepon tetap (`021…`, `+6221…`) ditolak | D9, G3 | 3.2.1 |
| AC-06 | Semua profil dengan nomor kanonik sama tampil; Admin wajib memilih; tanpa auto-link | AT-03; N2 | 3.2.4 |
| AC-07 | Nomor alternatif tidak mengubah nomor profil | AT-21; D4 | 3.2.4 |
| AC-08 | Nilai akses tersimpan sebagai ciphertext (kolom ≠ plaintext); tidak ada plaintext di DB | G1, §16.12 | 3.2.3 |
| AC-09 | Pesanan baru `baru_dicatat` dan punya riwayat | §7.1, §9.1 | 3.2.4 |
| AC-10 | Ke `dalam_pemeriksaan` tanpa penugasan aktif → ditolak | D11, D14 | 3.2.6 |
| AC-11 | Transisi di luar §2.2 atau milik slice berikutnya → ditolak; Teknisi tidak bisa mengubah status | FR-ADM-STS-08; D11/D14 | 3.2.6 |
| AC-12 | Batal dari `baru_dicatat`/`dalam_pemeriksaan`: alasan wajib dan tercatat; riwayat tetap | FR-ADM-STS-09, §16.10; G11a | 3.2.6 |
| AC-13 | Penugasan ulang satu transaksi; ≤ 1 aktif dijamin constraint DB | §9.1, AT-22 | 3.2.6 |
| AC-14 | Teknisi cabang lain / user bukan teknisi tidak bisa ditugaskan | ADR §4.5 | 3.2.6 |
| AC-15 | Antrean: penugasan aktif cabangnya, urut `orders.priority` (Tinggi dulu) lalu waktu dibuat | FR-TEK-ANT-01/12; D13 | 3.2.7 |
| AC-16 | Teknisi membuka pesanan tanpa penugasan lewat URL → 404 | AT-04 | 3.2.7 |
| AC-17 | Riwayat Teknisi: penugasan selesai tampil baca-saja; isi entri minimum; detail tetap baca-saja, foto/nilai/data pelanggan 404 (G1b) | D5; AT-16; G1b | 3.2.7 |
| AC-18 | Admin cabang A tidak melihat pesanan, foto, riwayat, atau nilai akses cabang B | ADR §4.5; H1 | 3.2.5 |
| AC-19 | `branch_id` dari input form ditolak/diabaikan | ADR §7.4 | 3.2.3 |
| AC-20 | Kategori dinonaktifkan tanpa dihapus; pesanan lama tetap menampilkannya | §14.4.1 | 3.2.2 (bagian 1 terpenuhi); bagian 2 menunggu tabel `orders` (3.2.3) dan tampilan pesanan (3.2.5) |
| AC-21 | ~~Kebutuhan awal wajib walaupun kategori kosong~~ Dihapus (CR-UJI-1); diganti uji: form tanpa kebutuhan awal, mode layanan wajib | D12 | 3.2.4 |
| AC-22 | Riwayat dari Orders; Customers tidak memakai kelas/route Orders; test arsitektur hijau | D10; AR-2 | 3.2.5 |
| AC-23 | Semua test Customers 3.1 tetap ada; hanya ekspektasi format dan field konfirmasi yang disesuaikan | — | 3.2.1 |
| AC-24 | Guest/Teknisi/Admin diuji di setiap route baru; hitungan route `StaffBranchContextTest` diperbarui | §16.15 | 3.2.8 |
| AC-25 | Ringkasan per `customer_id`, hanya cabang login; dua profil nomor sama punya angka berbeda | N3, H1 | 3.2.4 |
| AC-26 | Profil tanpa pesanan di cabang ini → 0 dan "—" | N2 | 3.2.4 |
| AC-27 | Profil lama dipilih → ≤ 10 riwayat terbaru + tombol Lihat Semua | H2 | 3.2.4 |
| AC-28 | Pesanan cabang lain tidak dihitung, tidak tampil, detail 404 | H1 | 3.2.5 |
| AC-29 | Nomor sudah dipakai → peringatan; profil baru tanpa konfirmasi → ditolak; dengan konfirmasi → dibuat. Berlaku di form pesanan dan Pelanggan 3.1 | H3 | 3.2.1, 3.2.4 |
| AC-30 | `customer_id` + profil baru sekaligus → ditolak; `customer_id` tidak ada → ditolak | N1 | 3.2.4 |
| AC-31 | Form pesanan tidak mengubah profil lama | [R] | 3.2.4 |
| AC-32 | Pesanan gagal → tidak ada profil baru yatim | §4.3 | 3.2.4 |
| AC-33 | `service_mode` ~~kosong/~~`ditunggu`/`ditinggal`; kosong dan lainnya ditolak (CR-UJI-2) | N4 | 3.2.4 |
| AC-34 | Mode layanan tidak mengubah status atau prioritas | N4, §7.3 | 3.2.4 |
| AC-35 | Teknisi/guest tidak bisa memanggil pencarian kandidat atau riwayat pelanggan | §9.3 | 3.2.4 |
| AC-36 | Kecocokan kandidat persis pada `+62` | D9 | 3.2.4 |
| AC-37 | Prioritas di `orders`, default `normal`, tetap sama setelah penugasan ulang | D13 | 3.2.3 |
| AC-38 | Hanya Admin mengubah prioritas; setiap perubahan menulis `order_priority_changes` (lama, baru, pengguna, waktu). Perilaku pada `selesai`/`dibatalkan` mengikuti **PRIO-1a** (OPEN; [R] ditolak tanpa histori) — test bagian ini ditulis setelah PRIO-1a diputuskan | D13, PRIO-1, PRIO-1a, FR-TEK-ANT-04 | 3.2.6 |
| AC-39 | Penulisan foto gagal (simulasi) → tidak ada pesanan, nomor, riwayat, atau file tersisa | §4.3 | 3.2.4 |
| AC-40 | Commit gagal setelah foto tertulis (simulasi) → file dihapus | §4.3 | 3.2.4 |
| AC-41 | Submit ulang token sama → tetap satu pesanan, redirect ke pesanan itu | §16.15 | 3.2.4 |
| AC-42 | Dua request bersamaan token sama → satu pesanan; file request kalah dibersihkan | §16.15 | 3.2.4 |
| AC-43 | Ringkasan memakai definisi §2.5; label "Pesanan terakhir" | RP-1, RP-2 | 3.2.4 |
| AC-44 | `orders:prune-orphan-photos --dry-run` hanya melapor; tanpa `--dry-run` hanya menghapus file yatim > 24 jam | §4.3 | 3.2.8 |
| **AC-45** | Edit profil 3.1: nomor diganti ke nomor yang dipakai profil lain → tanpa konfirmasi ditolak, dengan konfirmasi tersimpan; nomor tidak berubah → tanpa konfirmasi | H3a | 3.2.1 |
| **AC-46** | Tidak ada route update biasa data penerimaan; request PUT/PATCH ke pesanan → 404/405 | G12 | 3.2.5 |
| **AC-47** | Koreksi tanpa alasan → ditolak; koreksi sah menulis nilai lama + baru + pengguna + waktu; Teknisi → 403; daftar field yang boleh dikoreksi mengikuti G12a setelah diputuskan | G12, G12a | 3.2.5 |
| **AC-48** | Foto awal tidak bisa dihapus/diganti (tanpa route; percobaan lewat model ditolak) | D2 | 3.2.5 |
| **AC-49** | Foto tambahan tersimpan `is_initial = false`, tampil berlabel berbeda dari foto awal; batas sesuai O5; pengunggah sesuai G14a | D2, G14, O5, G14a | 3.2.5 |
| **AC-50** | Nilai akses tidak ada di HTML awal; hanya muncul lewat aksi lihat oleh pengguna berwenang; respons `no-store` | G1, §14.2.1 | 3.2.5, 3.2.7 |
| **AC-51** | Nilai akses dapat dilihat Admin cabang pesanan dan akun Teknisi dengan penugasan aktif pada pesanan itu di cabangnya; Admin cabang lain, Teknisi tanpa penugasan aktif, Teknisi cabang lain → 404; guest → login. Teknisi setelah penugasan berakhir → 404 (G1b) | G1, D5, AR-4, G1b | 3.2.5, 3.2.7 |
| **AC-52** | Nilai akses tidak muncul di log aplikasi/error, notifikasi, session flash setelah validasi gagal, riwayat koreksi/status/aktivitas yang terlihat pengguna, catatan audit keamanan, `toArray()`/JSON model, payload queue | G1, §16.12 | 3.2.4, 3.2.8 |
| **AC-53** | Masuk `dibatalkan` (3.2) atau `selesai` (Slice 6) → ciphertext NULL + `cleared_at` dalam transaksi yang sama; aksi lihat setelahnya tidak mengembalikan nilai. Penghapusan dari backup mengikuti opsi TS-2 yang disetujui (§4.9); test tidak mengklaim penghapusan dari backup | G1, TS-2 | 3.2.6 |
| **AC-54** | Urutan ke-10000 dalam satu periode menghasilkan `NS01-YYMM-10000`; tidak ada nomor dipakai ulang setelah pesanan batal | G13 | 3.2.3 |
| **AC-55** | Pergantian orang di akun Teknisi bersama tidak mengubah penugasan; tidak ada UI yang mengklaim identitas teknisi individual | G10, D8 | 3.2.7 |
| **AC-56** | *(Di luar 3.2; diuji di Slice 5/6.)* Batal dari `dalam_perbaikan`: sparepart diuji coba dan masih utuh + layak digunakan kembali + dapat dikembalikan → diizinkan; sparepart rusak / sudah digunakan secara permanen / tidak dapat dikembalikan / tidak dapat digunakan kembali → pembatalan berdasarkan kondisi sparepart ditolak; status uji coba saja tidak menolak pembatalan; alasan + kondisi sparepart wajib tercatat; pesanan tanpa sparepart mengikuti O6 | G11a, O6, §16.10 | Slice 5/6 |
| **AC-57** | Aksi lihat/ubah/hapus nilai akses menghasilkan satu catatan audit keamanan (akun, aksi, pesanan, cabang, waktu) **tanpa** nilai rahasia; catatan tidak tampil di riwayat/timeline pesanan; struktur mengikuti TS-3 setelah disetujui | §16.12, TS-3 | 3.2.5 |

---

## 7. Traceability ke SRS

| SRS | Isi ringkas | Keputusan | AC | Slice |
|---|---|---|---|---|
| FR-ADM-ORD-01 | Admin mencatat pesanan di toko | — | AC-09 | 3.2.4 |
| FR-ADM-ORD-02 | Form penerimaan + foto wajib | D2, D6/D12, G6 | AC-03, AC-21 | 3.2.4 |
| FR-ADM-ORD-03, §14.2.1, §16.12 | Akses perangkat terenkripsi, masked, terbatas, dihapus; akses dicatat tanpa nilai | G1, D5, AR-4 (+G1a, G1b, TS-1..3 OPEN) | AC-08, AC-50..53, AC-57 | 3.2.3–3.2.7 |
| FR-ADM-ORD-04, §9.1 | Nomor nota unik, sequence + lock | D1, G13 (CR format) | AC-01, AC-02, AC-54 | 3.2.3 |
| FR-ADM-ORD-06/07 | Daftar & detail pesanan | H1 | AC-18, AC-28 | 3.2.5 |
| FR-ADM-ORD-08, FR-ADM-CUS-08, AT-03 | Pencocokan WA ternormalisasi, ambigu dikonfirmasi | D9, G3, N1–N4, H3, H3a | AC-05, AC-06, AC-29, AC-36, AC-45 | 3.2.1, 3.2.4 |
| FR-PUB-02 | Nomor WA formulir konsultasi publik (di luar sub-slice 3.2; validasi saja, belum disimpan) | G3 (G3a OPEN) | — (`PublicConsultationWhatsAppTest`) | Consultations |
| FR-ADM-ORD-09 | Kebutuhan awal ≠ hasil diagnosis — permintaan pelanggan kini dicatat di Keluhan (CR-UJI-1) | D12 | AC-21 | 3.2.4 |
| FR-ADM-CUS-01, -03, -05 | Profil 1:N pesanan; aktif/berjalan | RP-1, RP-2, H1 | AC-25, AC-43 | 3.2.4 |
| FR-ADM-CUS-07 | Detail pelanggan + riwayat servis | D10, H1, H2 | AC-22, AC-27, AC-28 | 3.2.5 |
| FR-ADM-STS-08, §9.1 | Transisi sah + riwayat | D11, D14 | AC-10, AC-11 | 3.2.6 |
| FR-ADM-STS-09, §16.10 | Batal + alasan; batal setelah pengerjaan berbasis kondisi sparepart | G11a (O6, O7, O8 OPEN) | AC-12, AC-56 | 3.2.6, Slice 5/6 |
| FR-TEK-ANT-01/12, AT-04 | Antrean & isolasi teknisi | D5, AR-4 | AC-15, AC-16 | 3.2.7 |
| FR-TEK-ANT-08, FR-TEK-DSH-12 | Jumlah Prioritas Tinggi; prioritas & tugas dari DB | D13 (CR-3.2-2), D5 | AC-15 | 3.2.7 |
| FR-TEK-DSH-01, AT-16 | Dashboard/riwayat "milik teknisi login" dengan akun bersama | D5, D8, G10, G1b | AC-17, AC-55 | 3.2.7 |
| FR-TEK-ANT-04, §14.2.5, AT-22 | Prioritas + penugasan ulang dengan histori | D13, PRIO-1, PRIO-1a | AC-13, AC-37, AC-38 | 3.2.6 |
| FR-TEK-ANT-05, §9.1 | Satu penugasan aktif | — | AC-13 | 3.2.6 |
| FR-TEK-ANT-06/11, §7.2, §7.3 | Status diagnosis terpisah | G11b | — | Slice 3 |
| §14.2.4, DEC-18, AT-21 | Nomor alternatif | D4, G8 | AC-07 | 3.2.4 |
| §14.2.6, DEC-20, AT-23 | Foto per tahap, pengunggah, waktu | D2, G14, O5, G14a, G1b | AC-03, AC-04, AC-48, AC-49 | 3.2.4, 3.2.5 |
| §14.4.1, DEC-25 | Kategori layanan, nonaktif | D6 | AC-20 | 3.2.2 |
| §16.3, TECH-ACCOUNT-01 | Akun Teknisi bersama, nama opsional | D8, G10 | AC-55 | 3.2.7 |
| §16.4 | Ditunggu/Ditinggal | N4 | AC-33, AC-34 | 3.2.4 |
| §16.6, §16.7 | Kerusakan tambahan; draft diagnosis | G11b, G10 | — | Slice 3/5 |
| §16.15 | Kirim ganda, hak akses salah | — | AC-24, AC-41, AC-42 | 3.2.4, 3.2.8 |
| §8 tabel 7 | Prioritas di `order_assignments` | D13 (CR) | AC-37 | 3.2.3 |
| §16.18 | Perubahan rancangan tabel dengan alasan | CR prioritas, tabel baru | — | 3.2.0 |
| ADR-001 §4.5, §7.4 | Isolasi cabang | H1, AR-3 | AC-18, AC-19 | semua |

### 7.1 Scope change terhadap SRS (wajib masuk revisi SRS berikutnya, §16.19)

| CR | SRS | Perubahan | Dasar |
|---|---|---|---|
| CR-3.2-1 | FR-ADM-ORD-04 contoh `NS-YYMM-0001`; ADR-001 §6.2 | `NS01-YYMM-0001`, per cabang, digit bertambah > 9999 | D1, G13 |
| CR-3.2-2 | §8 tabel 7 | Prioritas di `orders` + `order_priority_changes` | D13, PRIO-1, §16.18 |
| CR-3.2-3 | FR-ADM-ORD-08 | WA kanonik `+62`, tampilan `08`; hanya nomor HP Indonesia | D9, G3 |
| CR-3.2-4 | §16.12 butir 7 | Akses perangkat dihapus saat `dibatalkan` (bukan menunggu perangkat dikembalikan) | G1 |
| CR-3.2-5 | FR-ADM-ORD-02 vs §14.4.1 | Kategori opsional, kebutuhan awal teks wajib | D6, D12 |
| CR-3.2-6 | — (SRS tidak mengatur) | Data penerimaan terkunci + koreksi beralasan; foto tambahan | G12, D2, G14 |
| CR-3.2-7 | ADR-001 §4.2 | Riwayat dan ringkasan pelanggan per cabang, profil global | H1 |

---

## 8. Implementation Roadmap

Setiap slice: test ditulis, test lulus, diff diperiksa, satu commit, lalu **menunggu persetujuan
pemilik** sebelum slice berikutnya. Migration development hanya setelah persetujuan.

| Slice | Isi | AC | Butuh sebelum mulai |
|---|---|---|---|
| **3.2.0** | Hanya dokumentasi (dokumen ini + sinkronisasi OPEN-DECISIONS, ADR, MODULE-MAP, REQUIREMENT-MATRIX) | — | — |
| **3.2.1** — **IMPLEMENTED** | `WhatsAppNumber`, `CustomersByPhone`; konfirmasi H3 (tambah) dan H3a (edit) di Pelanggan 3.1; migration data `+62`; penyesuaian test 3.1 | 05, 23, 29 (3.1), 45 | — (G3 FINAL; G3a tidak memblokir) |
| **3.2.2** — **IMPLEMENTED** (`2a44ac5`) | `service_categories` + CRUD; `OrdersServiceProvider` + composer navigasi Customers (AR-2) | 20 (bagian 1; bagian 2 → 3.2.3/3.2.5) | T2 (disetujui, diimplementasikan), T3 (disetujui) |
| **3.2.3** — **IMPLEMENTED** (`5bac028`) | Skema: `order_number_sequences`, `orders`, `order_status_histories`, `order_assignments`, `order_photos`, `order_priority_changes`, `order_corrections`, `order_device_accesses`; enum, model, factory; `OrderNumberGenerator`; `DeviceAccessVault`; pendaftaran test arsitektur | 01, 02, 08, 19, 37, 54 | T1, T5, G2, G6, G8, G1a, TS-1, TS-2 — **semua FINAL** (1 Des 2026) |
| **3.2.4** — **IMPLEMENTED** (`c5d9436`) | Form penerimaan: kandidat + ringkasan + 10 riwayat, profil baru + H3, `submission_token`, `OrderIntakeService` (foto + cleanup), input akses perangkat | 03, 06, 07, 09, 21, 25–27, 29–36, 39–43, 52 | (RP-1/RP-2 FINAL) |
| **3.2.5** — **IMPLEMENTED** (`44e7685`) | Daftar & detail `admin/pesanan` dari DB; foto berlabel awal/tambahan; tambah foto; koreksi beralasan; lihat nilai akses (Admin); riwayat lengkap; composer tautan detail pelanggan | 04, 18, 22, 28, 46–51, 57 | O5, G12a, G14a, TS-3 — **semua FINAL** (1 Des 2026) |
| **3.2.6** — **IMPLEMENTED, menunggu persetujuan** | `AssignmentService`, `StatusTransitionService` (termasuk hapus nilai akses saat terminal), `PriorityService` + histori, batal dengan alasan, `OrderPolicy` | 10–14, 38, 53 | **O8**; TS-2 (cara penghapusan, AC-53). **PRIO-1a** menghalangi penyelesaian slice, bukan awal pengerjaan (lihat catatan di bawah) |
| **3.2.7** | Teknisi: antrean, detail baca-saja, lihat nilai akses saat penugasan aktif, riwayat baca-saja, kartu dashboard yang bisa dihitung | 15–17, 50, 51, 55 | **G1b** |
| **3.2.8** | Hardening: isolasi lengkap, AC-24, uji kebocoran rahasia, `orders:prune-orphan-photos` + jadwal, sinkronisasi docs | 24, 44, 52 | **T4** |

Catatan 3.2.6 dan PRIO-1a: pengerjaan boleh dimulai setelah O8 dan TS-2 diputuskan, tanpa menunggu PRIO-1a.
Bagian AC-38 tentang status terminal ditulis dan diuji setelah PRIO-1a diputuskan. Slice tidak dicommit
sebagai selesai dan tidak dinyatakan lulus sebelum bagian itu diuji.

Di luar Fase 3.2: catatan progres teknisi append-only (G10) dan status diagnosis (G11b) → Slice 3;
pembatalan saat `dalam_perbaikan` (G11a, O6; AC-56) → Slice 5/6; refund (O7) → Slice 6; penghapusan nilai
akses saat `selesai` diuji ulang di Slice 6.

---

## 9. Konflik SRS yang masih ada

| # | Konflik | Status |
|---|---|---|
| KS-1 | §7.1 (`dibatalkan` hanya dari status awal / penolakan) vs §16.10 (batal setelah pengerjaan dimulai) | **Diselesaikan** oleh G11a: transisi `dalam_perbaikan → dibatalkan` dengan syarat kondisi sparepart setelah uji coba (§2.10). Sisa: O6 (tanpa sparepart). |
| KS-2 | §16.6 (kerusakan tambahan ditolak → lanjut lingkup lama) vs G11a | Tidak bertentangan langsung; ditinjau di spesifikasi Slice 5. |
| KS-3 | §7.2 tidak punya tabel transisi status diagnosis | Aturan G11b FINAL; detail transisi disusun di spesifikasi Slice 3 dan diajukan untuk persetujuan. |
| KS-4 | §16.12 hapus akses pesanan batal "setelah perangkat dikembalikan" vs G1 "saat `dibatalkan`" | Keputusan terbaru (G1) dipakai; dicatat CR-3.2-4. Akibat: Teknisi tidak dapat membuka perangkat setelah status batal (dianggap tidak dibutuhkan). |
| KS-5 | §16.12 "setiap akses dicatat tanpa nilai" vs G1 "tidak muncul di riwayat aktivitas" | Tidak bertentangan: larangan G1 untuk **nilai rahasia**; peristiwa akses dicatat tanpa nilai di audit keamanan yang terpisah dari riwayat aktivitas pengguna (§2.6). Mekanisme = TS-3 OPEN. |
| KS-6 | §14.2.1 pilihan metode akses (5 opsi) + §16.12 "akses tidak diberikan" vs G1 "tanpa empat pilihan status" | **OPEN G1a.** |
| KS-7 | §8 tabel 7 prioritas di penugasan | CR-3.2-2. |
| KS-8 | FR-TEK-DSH-01, FR-TEK-ANT-12, AT-16 "pekerjaan yang ditugaskan kepadanya" vs akun Teknisi bersama | Diselesaikan D5/D8/G10: isolasi per role dan cabang, bukan per individu. |

## 10. Risiko keamanan dan migrasi data

| Risiko | Mitigasi |
|---|---|
| Rahasia akses bocor lewat session flash saat validasi gagal | `dontFlash`, uji AC-52 |
| Rahasia terserialisasi (`toArray`, JSON, queue, log exception dengan atribut model) | Tabel terpisah, `$hidden`, tidak pernah di-eager-load di daftar; uji AC-52 |
| Rotasi/hilangnya kunci membuat ciphertext tak terbaca | Kunci khusus terdokumentasi (TS-2, §4.9); rotasi butuh re-enkripsi; pada opsi TS-2-C restore menghilangkan nilai pesanan aktif |
| Ciphertext tetap ada di backup setelah "dihapus" — NULL di DB tidak menghapus salinan backup/snapshot | TS-2 OPEN (§4.9): opsi TS-2-B (kunci khusus di luar backup), TS-2-C (kunci per data + *cryptographic erasure*), atau TS-2-B + TS-2-D (rotasi kunci periodik). Tanpa TS-2-C/TS-2-D, salinan terbaca selama retensi 30 hari/12 bulan (§16.14) bila kunci ikut bocor |
| Nomor nota mudah ditebak untuk tracking publik | OD-32 (Slice 4) |
| Migrasi WA ke `+62` mengubah data 3.1 | Gagal-tertutup, hanya kolom `phone`, `updated_at` tetap, cek `migrate:status` → `--pretend` → eksekusi; `down()` no-op (konversi tidak dibalik) |
| Rollback `--step` menghapus tabel modul (customers, orders) | ADR-001 §7.2 prosedur rollback berlaku juga untuk tabel Orders |
| File foto yatim saat proses mati | `orders:prune-orphan-photos` harian 03:00 WIB (T4 FINAL; butuh cron `schedule:run`, OD-27) |
| Lock nomor nota ditahan selama penulisan foto | Dapat diterima untuk volume toko; dicatat |
| Akun Teknisi bersama: jejak "siapa" tidak individual | Tidak diklaim (G10, D8); audit keamanan mencatat akun, bukan orang; OD-21 ditunda |
| Teknisi masih membuka data pesanan setelah penugasan berakhir | G1b FINAL: detail baca-saja, foto/nilai/data pelanggan 404 (§1.1d, §2.11) |
