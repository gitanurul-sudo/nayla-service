# ADR-001 — Kesiapan Multi-Cabang dan Isolasi Data per Cabang

- **Status:** Diterima sebagai persyaratan arsitektur. Fitur multi-cabang ditunda; **fondasi
  `branches` + `branch_id` disiapkan sejak V1** (OD-01, OD-34, OD-35 FINAL — lihat §7).
- **Tanggal:** 14 November 2026 (diperbarui 14 November 2026: OD-01, OD-34, OD-35 FINAL;
  16 November 2026: OD-02, OD-03 FINAL, OD-07 FINAL sebagian — §6, §7.1)
- **Sumber:** Keputusan pemilik proyek (koreksi business requirement, 14 November 2026).
- **Hubungan dengan SRS v0.6:** SRS v0.6 belum membahas multi-cabang. Menurut §16.19,
  kebutuhan baru di luar v0.6 dicatat sebagai change request. Dokumen ini adalah catatan
  change request tersebut dan perlu dimasukkan ke revisi SRS berikutnya.

---

## 1. Kondisi V1 (diimplementasikan sekarang)

1. Sistem dipakai oleh **satu cabang**.
2. Ada **satu akun Admin** dan **satu akun Teknisi** untuk cabang tersebut.
3. Customer mengakses website publik tanpa login.
4. Admin dan Teknisi memakai satu portal login (`/login`), lalu diarahkan sesuai role.
5. Role Owner **belum** ada.
6. Pengelolaan multi-cabang **belum** ada (tidak ada UI cabang, tidak ada pemilihan atau
   perpindahan cabang). **Fondasi data cabang disiapkan sejak V1** (OD-01 FINAL): tabel `branches`
   berisi satu cabang aktif `NS01` / `Nayla Service – Cabang ITC`, dan akun Admin/Teknisi
   terhubung ke cabang tersebut (§7).

Akun V1 (satu Admin, satu Teknisi) sudah dibuat lewat provisioning `php artisan nayla:staff-create`.
Setelah fondasi 2.1, akun yang ada dihubungkan ke `NS01` oleh Migration C (§7.2) dan akun baru
selalu dibuat dengan `branch_id` (§7.3 C).

## 2. Rencana masa depan (belum diimplementasikan)

1. Sistem dikembangkan menjadi multi-cabang.
2. Role **Owner** untuk pemilik usaha, dengan akses melihat dan mengelola seluruh cabang sesuai permission.
3. Setiap cabang memiliki akun Admin dan Teknisi sendiri.
4. Admin hanya boleh mengakses data cabangnya.
5. Teknisi hanya boleh mengakses pekerjaan cabangnya.
6. Data pesanan, servis, stok, pembayaran, dan laporan terisolasi per cabang.

## 3. Aturan yang berlaku SEKARANG agar tidak menghalangi multi-cabang

Aturan berikut sudah ditegakkan di Fase 1.2 dan wajib dipertahankan:

| Aturan | Penerapan saat ini |
|---|---|
| Jumlah akun Admin/Teknisi tidak dibatasi secara global | `nayla:staff-create` hanya memberi *catatan* jika role yang sama sudah ada, tidak menolak. Tidak ada constraint unik pada `users.role`. Dijaga oleh test. |
| Role dapat diperluas | `users.role` bertipe string (bukan ENUM MySQL); daftar role ada di `App\Modules\Users\Enums\Role`. Menambah Owner = menambah case enum + aturan otorisasi, tanpa ALTER kolom. |
| Middleware role gagal-tertutup | Role yang tidak dikenal ditolak (403). Owner tidak otomatis mendapat akses ke area mana pun. |
| Tidak ada unique constraint yang mengikat satu akun per role | Satu-satunya constraint unik pada `users` adalah `email` (setiap akun harus memiliki email berbeda; tidak membatasi jumlah akun per role atau per cabang). |

## 4. Persyaratan arsitektur WAJIB sebelum modul bisnis dibuat

Modul bisnis (Consultations, Customers, Orders, Diagnosis, Repairs, Inventory, Purchases,
SupplierReturns, Payments, Warranties, Reports, Tracking) **tidak boleh** dimulai sebelum
keputusan di bagian 6 yang **relevan dengan modul tersebut** diambil dan rancangan berikut
disetujui (pemetaan keputusan → slice ada di `docs/implementation/PHASE-2-ROADMAP.md`).

### 4.1 Kolom `branch_id`

- Setiap **tabel akar transaksi** wajib memiliki `branch_id` (foreign key ke tabel cabang,
  `ON DELETE RESTRICT`, ber-index) sejak migration pertamanya, walaupun V1 hanya satu cabang.
  Menambahkannya belakangan berarti mengisi ulang data lama dan berisiko bocor antar-cabang.
- Tabel turunan boleh mewarisi cabang melalui tabel induknya (mis. `order_photos` lewat
  `orders`), **kecuali** tabel yang sering dijumlahkan untuk laporan, yang sebaiknya juga
  menyimpan `branch_id` agar query laporan tidak bergantung pada join panjang.

Klasifikasi per tabel beserta alasannya ditetapkan di **§7.1** (setelah OD-01 FINAL).
Ringkasnya:

| Kelompok | Tabel | `branch_id` |
|---|---|---|
| Akar transaksi & laporan | `orders`, `payments`, `stock_movements`, `purchases`*, `supplier_returns`*, `consultations` | wajib |
| Urutan nomor per cabang | `order_number_sequences` (OD-03, `UNIQUE(branch_id, period)`) | wajib |
| Akun & jejak | `users`, `audit_logs` | nullable |
| Turunan pesanan / transaksi | `order_photos`, `order_assignments`, `order_status_histories`, `order_priority_changes`*, `order_corrections`*, `order_device_accesses`*, `order_publications`, `diagnoses`, `diagnosis_versions`, `diagnosis_part_needs`, `quotes`, `quote_decisions`, `device_handovers`, item pembelian/retur*, garansi* | mewarisi dari induk |
| Data global | `customers` (OD-02), `service_categories`* (OD-07, bagian kategori layanan) | tidak ada |
| **Menunggu keputusan bisnis** (bagian 6) | `spare_parts` & saldo stok (OD-06), `spare_part_categories`*, `device_models`, `spare_part_device_model` (OD-07, bagian sparepart & model HP) | tergantung keputusan |

\* Nama tabel belum final.

### 4.2 Isolasi akses

- Isolasi wajib ditegakkan di **backend**, bukan hanya dengan menyembunyikan menu.
- Setiap query data bisnis untuk Admin/Teknisi wajib dibatasi ke cabang akun yang login,
  diterapkan **terpusat** (satu mekanisme bersama di `app/Support`, misalnya scope query
  cabang + pemeriksaan Policy), bukan ditulis ulang di setiap controller.
- Akses ke data cabang lain dengan mengganti ID di URL harus menghasilkan 404/403
  (perluasan AT-04 ke level cabang).
- Owner melihat lintas cabang hanya melalui permission eksplisit, bukan dengan melewati
  scope secara diam-diam.
- Data yang dibuat selalu mengambil `branch_id` dari akun yang login (atau pilihan cabang
  Owner yang divalidasi), tidak pernah dari input form mentah.

### 4.3 Constraint unik

- Constraint unik pada data bisnis harus mempertimbangkan cabang, misalnya
  `UNIQUE(branch_id, kode)` bila kode hanya unik per cabang.
- Jangan membuat constraint unik yang melarang penambahan akun Admin/Teknisi di cabang lain.

### 4.4 Laporan

- Laporan (Pemasukan Kas, Laba Kotor, inventori, tahunan) dihitung per cabang.
- Agregasi lintas cabang hanya untuk Owner, dengan filter cabang yang eksplisit.

### 4.5 Pengujian wajib saat modul bisnis dibuat

- Admin cabang A tidak dapat melihat/mengubah data cabang B (termasuk via URL/ID).
- Teknisi cabang A tidak dapat melihat pekerjaan cabang B.
- Laporan cabang A tidak memuat transaksi cabang B.
- Data baru otomatis memakai cabang akun yang login.

## 5. Dampak pada modul Authentication & Users

**Sejak V1 (fondasi 2.1):**
1. Tabel `branches` dibuat di `app/Support` (§7.2).
2. `users.branch_id` ditambahkan; di database nullable (hanya untuk Owner kelak), tetapi aplikasi
   **mewajibkan** cabang yang valid untuk Admin dan Teknisi (§7.3 A). Akun V1 dihubungkan ke `NS01`
   (§7.2 Migration C).

**Saat multi-cabang (nanti, melalui change request):**
3. Kode cabang dipromosikan dari `app/Support` menjadi modul cabang (nama usulan: `Branches`)
   bila UI pengelolaan cabang dibutuhkan, karena modul tersebut tidak termasuk 14 modul SRS §16.2.
4. Menambah role `owner` dan model permission (Owner tanpa `branch_id`, akses lintas cabang hanya
   lewat permission eksplisit — §4.2).
5. Memperbarui peta dependency di `tests/Unit/Architecture/ModuleDependencyTest.php`
   (modul bisnis → Branches; Branches tidak bergantung ke modul bisnis).

## 6. Keputusan bisnis multi-cabang

Tidak boleh diputuskan sendiri oleh developer. Status definitif setiap butir dicatat di
`docs/implementation/OPEN-DECISIONS.md` (kolom OD).

1. **Pelanggan (OD-02) — FINAL (16 November 2026):** satu profil pelanggan dipakai bersama semua
   cabang (`customers` tanpa `branch_id`). Riwayat dan hitungan servis hanya dari cabang Admin yang
   login; detail pesanan cabang lain tidak dapat dibuka.
2. **Nomor nota (OD-03) — FINAL (16 November 2026):** `NS01-YYMM-0001`; urutan per cabang dengan
   kode cabang di nomor; reset bulanan; tanpa pemakaian ulang; digit bertambah > 9999.
3. **Konsultasi publik:** bagaimana konsultasi diarahkan ke cabang (pelanggan memilih cabang,
   Admin membagi, atau terlihat semua cabang)?
4. **Tracking publik:** apakah halaman tracking menampilkan nama/alamat cabang?
5. **Sparepart dan stok:** katalog sparepart global dengan stok per cabang, atau katalog dan
   stok sepenuhnya per cabang? Apakah ada transfer stok antar-cabang?
6. **Master data (OD-07) — FINAL sebagian:** kategori layanan **global** (FINAL, 16 November 2026).
   Kategori sparepart dan model HP: global atau per cabang? (**OPEN**, fase inventori).
7. **Owner:** daftar permission Owner (hanya melihat, atau juga mengubah/menghapus; apakah
   Owner boleh mencatat transaksi atas nama cabang).
8. **Garansi:** apakah klaim garansi boleh diajukan di cabang yang berbeda dari cabang servis asal?

Butir 3, 4, 5, 7, 8 masih **OPEN** (OD-04, OD-05, OD-06, OD-08, OD-09). Rincian keputusan Fase 3.2:
`docs/implementation/PHASE-3.2-ORDERS-SPEC.md` §1.

## 7. Keputusan fondasi cabang — OD-01, OD-34, OD-35 (FINAL, 14 November 2026)

**Keputusan pemilik proyek:**
- Tabel `branches` disiapkan sejak V1; V1 hanya memiliki **satu cabang aktif**.
- `branch_id` disiapkan pada tabel yang relevan (§7.1).
- Tidak ada UI pengelolaan cabang, tidak ada role Owner, tidak ada fitur multi-cabang.
- Admin dan Teknisi tetap masing-masing satu akun pada V1.

**Konsistensi dengan SRS v0.6:**
- §16.2: tetap satu deployment dan **satu database**; `branch_id` adalah kolom, bukan database
  terpisah per cabang. Bukan microservices.
- §16.18: SRS mengizinkan perubahan terhadap rancangan 22 tabel bila ada kebutuhan yang tidak
  tercakup, dengan alasan dan dampak — tabel `branches` dan kolom `branch_id` dicatat di sini.
- §16.19: kebutuhan baru dicatat sebagai change request (ADR ini) sampai SRS direvisi.
- §16.2 / ARCH-01: tidak menambah modul ke-15. Tabel `branches` dimiliki `app/Support`
  (komponen lintas modul yang disetujui sejak Fase 0) karena setiap modul bisnis membutuhkannya.
- DEC-15 / §16.3: tidak ada role Owner; role tetap `admin` dan `teknisi`.

### 7.1 Tabel yang membutuhkan `branch_id`

Kriteria: (1) tabel akar transaksi yang datanya harus terisolasi per cabang (§2 butir 6),
(2) tabel yang dijumlahkan langsung oleh laporan per cabang (§4.4) sehingga tidak bergantung pada
join panjang, (3) tabel turunan yang **selalu** mengikuti induknya cukup mewarisi lewat foreign key.

| Tabel | `branch_id` | Alasan |
|---|---|---|
| `branches` | — (tabel cabang) | Sumber cabang; V1 berisi satu baris. |
| `users` | **Ya, nullable** | Akun Admin/Teknisi milik satu cabang (ADR §2.3); nullable untuk Owner di masa depan. V1: akun Admin dan Teknisi yang ada dihubungkan ke `NS01` oleh Migration C (§7.2). |
| `orders` | **Ya, wajib** | Pusat transaksi (SRS §8); pesanan & servis terisolasi per cabang. |
| `payments` | **Ya, wajib** | Akar keuangan; Pemasukan Kas dihitung per cabang per tanggal (§15.2, §16.13) tanpa join ke `orders`. Harus sama dengan cabang pesanan. |
| `stock_movements` | **Ya, wajib** | Stok terisolasi per cabang (§2 butir 7); ledger dan modal terpakai dihitung per cabang (§9.2, §15). |
| `purchases`* | **Ya, wajib** | Stok masuk ke cabang yang membeli (§14.4.3, §16.9). Item pembelian mewarisi dari `purchases`. |
| `supplier_returns`* | **Ya, wajib** | Barang retur keluar dari stok cabang tertentu (§16.9). |
| `consultations` | **Ya, wajib** | Konsultasi ditangani Admin cabang. Form publik memakai `PublicBranchContext` (§7.3 B); sisi Admin memakai `StaffBranchContext` (§7.3 A). Cara mengarahkan konsultasi ke cabang saat multi-cabang = OD-04. |
| `audit_logs` | **Ya, nullable** | Jejak per cabang; nullable untuk aksi tanpa konteks cabang (mis. login gagal). |
| `order_number_sequences` | **Ya, wajib** (OD-03 FINAL) | Nomor nota per cabang `NS01-YYMM-0001`: `UNIQUE(branch_id, period)`, memakai `BelongsToBranch`; wajib didaftarkan di `BRANCH_SCOPED_TABLES` (T1 — keputusan disetujui, implementasi belum dilakukan). |
| `customers` | **Tidak — global** (OD-02 FINAL) | Profil global lintas cabang; cabang dibawa oleh `orders`. Riwayat dan ringkasan servis pelanggan dihitung dari `orders` sehingga otomatis terbatas cabang login (H1). |
| `spare_parts` (stok terkini) | **Tergantung OD-06** | Katalog per cabang → `branch_id` di `spare_parts`; katalog global → stok per cabang disimpan di tabel saldo per cabang dan `spare_parts` tanpa `branch_id`. Apa pun pilihannya, **stok** tetap per cabang. |
| `service_categories`* | **Tidak — global** (OD-07, bagian kategori layanan FINAL) | Master data global; katalog boleh kosong (D6). |
| `spare_part_categories`*, `device_models`, `spare_part_device_model` | **Tergantung OD-07** (bagian OPEN) | Master data global atau per cabang (fase inventori). |
| `order_photos`, `order_assignments`, `order_status_histories`, `order_priority_changes`*, `order_corrections`*, `order_device_accesses`*, `order_publications`, `device_handovers`, `diagnoses`, `diagnosis_versions`, `diagnosis_part_needs`, `quotes`, `quote_decisions` | **Tidak** (mewarisi dari `orders`) | Selalu satu pesanan; isolasi ditegakkan lewat pesanan induk. Tiga tabel bertanda `*` berasal dari keputusan Fase 3.2 (PRIO-1, G12, G1; `order_device_accesses` masih usulan TS-2; pendaftaran `TABLE_OWNERS` = T5 OPEN). |
| `purchase_items`*, item retur* | **Tidak** (mewarisi dari induk) | Selalu satu transaksi induk. |
| Garansi item*, klaim garansi* | **Tidak pada V1** (mewarisi dari `orders`) | Klaim lintas cabang = OD-09. |
| Tabel bawaan Laravel (`sessions`, `cache`, `jobs`, dll.) | **Tidak** | Bukan data bisnis. |

\* Nama tabel belum final.

Aturan kolom: `foreignId('branch_id')` → `branches.id`, `ON DELETE RESTRICT`, ber-index;
`NOT NULL` kecuali `users` dan `audit_logs`. Constraint unik bisnis yang hanya berlaku per cabang
memakai `UNIQUE(branch_id, …)` (§4.3). Tabel yang memiliki `branch_id` sekaligus mengacu ke
pesanan (mis. `payments`, `stock_movements` pemakaian) wajib divalidasi di service agar cabangnya
sama dengan cabang pesanan.

`users.branch_id` nullable **di database** hanya untuk Owner di masa depan. Pada aplikasi,
akun `admin` dan `teknisi` **wajib** memiliki `branch_id` yang valid (§7.3 A).

### 7.2 Cabang pertama dan migration fondasi

**Keputusan OD-34 (FINAL):** cabang pertama bernama **`Nayla Service – Cabang ITC`**, kode
**`NS01`**, status **aktif**. Nama ditulis persis termasuk tanda pisah "–" (en dash, UTF-8).

**Keputusan OD-35 (FINAL):** tambahkan `users.branch_id`; hubungkan akun Admin dan akun Teknisi
yang sudah ada ke cabang `NS01`. Email, password, role, `is_active`, dan `updated_at` dipertahankan
persis; akun tidak dibuat ulang, tidak dihapus, dan kredensial tidak diganti.

Strategi: **tiga migration terpisah, dijalankan berurutan A → B → C.** Bagian ini adalah
**satu-satunya spesifikasi lengkap** Migration A, B, dan C; dokumen lain hanya merangkum dan
merujuk ke sini.

**Migration A — `create_branches_table`** (struktur + data cabang)
1. Membuat `branches` (`id`, `code` unik, `name`, `is_active`, timestamps) **bila tabel belum ada**
   (aman dijalankan ulang setelah kegagalan sebagian, karena `CREATE TABLE` di MySQL ter-commit
   otomatis).
2. Mencari cabang dengan **kode `NS01`** (bukan `id`) dan bertindak sesuai tabel berikut:

   | Kondisi | Tindakan |
   |---|---|
   | `NS01` belum ada | Sisipkan `NS01` / `Nayla Service – Cabang ITC` / aktif (OD-34). |
   | `NS01` ada, nama persis dan aktif | Tidak ada perubahan (idempoten). |
   | `NS01` ada, nama berbeda | **Gagal**. |
   | `NS01` ada, nonaktif | **Gagal**. |

   Nama dibandingkan ketat di PHP, byte demi byte (bukan collation MySQL yang mengabaikan huruf
   besar/kecil); "-" dan "–" dianggap berbeda. Pesan kegagalan menyebut kode, nilai yang
   diharapkan, dan atribut yang tidak sesuai. Data cabang yang sudah ada **tidak pernah** ditimpa
   atau diubah.
3. Memakai migration, bukan seeder atau perintah artisan, agar setiap database baru (termasuk
   `nayla_service_test` melalui `RefreshDatabase`) **pasti** memiliki `NS01` sebelum migration lain
   yang memakai `branch_id`; seeder tidak dijalankan otomatis dan kebijakan proyek tidak
   menjalankan seeder di development. Tidak ada UI cabang.

**Migration B — `add_branch_id_to_users_table`** (struktur `users` saja)
- Menambah `users.branch_id` nullable, foreign key ke `branches.id`, `ON DELETE RESTRICT`,
  ber-index. Tidak membaca maupun mengubah data akun; satu-satunya perubahan adalah struktur
  (kolom baru bernilai NULL).
- Dipisahkan dari pengisian data karena MySQL melakukan *implicit commit* pada `ALTER TABLE`:
  bila digabung dan validasi data gagal, kolom terlanjur dibuat sementara migration tercatat gagal.

**Migration C — `assign_existing_staff_to_first_branch`** (data `users.branch_id` saja, satu transaksi)

Prinsip: **validasi seluruh kondisi lebih dulu, baru menulis.** Semua pemeriksaan (langkah 1–4)
selesai sebelum ada satu pun update, dan seluruh langkah berada dalam satu database transaction
dengan baris `users` dibaca memakai lock (`SELECT … FOR UPDATE`).

1. Cari cabang dengan **kode `NS01`** (bukan ID). Tidak ada, nonaktif, atau nama tidak persis
   `Nayla Service – Cabang ITC` → **gagal**.
2. Ada akun dengan role selain `admin`/`teknisi` → **gagal**.
3. Untuk masing-masing role `admin` dan `teknisi`, hitung **TOTAL** akun pada role tersebut
   (termasuk yang sudah memiliki `branch_id`) — **tanpa ID akun hardcoded**:

   | Total akun per role | `branch_id` akun | Tindakan |
   |---|---|---|
   | 0 | — | Lewati (database baru/test kosong tetap aman) |
   | Tepat 1 | NULL | Tandai untuk diisi dengan id cabang `NS01` |
   | Tepat 1 | sudah `NS01` | Tidak diubah |
   | Tepat 1 | cabang lain | **Gagal** |
   | Lebih dari 1 | apa pun (termasuk sebagian/seluruhnya sudah `NS01`) | **Gagal** |

4. Bila ada satu saja kondisi gagal dari langkah 1–3 → hentikan sebelum menulis apa pun.
5. Update hanya kolom `branch_id` lewat query builder per primary key yang ditandai di langkah 3
   (bukan Eloquent), dengan syarat tambahan `branch_id IS NULL` pada klausa `WHERE`; setiap update
   wajib mengenai tepat satu baris. `updated_at` dan kolom lain **tidak berubah**.
6. Bandingkan `email`, `password`, `role`, `is_active`, dan `updated_at` setiap akun sebelum dan
   sesudah update; ada selisih → transaksi dibatalkan dan migration gagal.
7. Gagal di langkah mana pun = **tidak ada satu pun data akun yang berubah**. Pesan kegagalan
   menyebut penyebab, role, dan jumlah akun per kategori `branch_id` (kosong / `NS01` / lain),
   **tanpa** email lengkap atau hash password.
8. `down()` tidak mengubah data (kolom dihapus oleh `down()` Migration B bila rollback).

**Keamanan rollback A, B, C:** `down()` ketiga migration menjalankan guard yang sama sebelum
perubahan apa pun. Rollback hanya diizinkan bila tabel `branches` kosong atau hanya berisi `NS01`
dengan identitas asli (kode, nama persis, aktif). Cabang tambahan atau identitas `NS01` yang berubah →
seluruh rollback ditolak; karena C di-rollback pertama (C → B → A), `users.branch_id` dan data
cabang tidak pernah terhapus sebagian. Foreign key `RESTRICT` yang masih merujuk `branches` juga
membuat rollback A gagal dengan aman.

**Rollback fondasi setelah Fase 3.1 (16 November 2026):** migration
`2026_11_15_100001_create_customers_table` kini berada **setelah** Migration A, B, C. Akibatnya
`php artisan migrate:rollback --step=N` tidak lagi menyentuh A/B/C lebih dulu — langkah pertama
justru menjalankan `down()` customers dan **menghapus tabel `customers` beserta seluruh datanya**.
Rollback fondasi cabang **dilarang** memakai `--step` saja. Target migration harus eksplisit:
sebutkan file A/B/C dengan `--path` (urutan C → B → A) dan pastikan dulu bahwa yang akan
di-rollback memang hanya A/B/C. Catatan: Laravel tetap memilih kandidat dari batch/step terakhir
di tabel `migrations` lalu menyaringnya dengan `--path`, jadi `--path` saja tidak menjamin target
tercapai bila customers berada di batch yang sama atau lebih baru. Prosedur wajib:
`php artisan migrate:status` → `migrate:rollback ... --pretend` untuk melihat persis migration
yang akan dijalankan → baru eksekusi → `migrate:status` lagi. Bila tabel `customers` sudah berisi
data, keputusan menghapusnya harus diambil secara sadar dan terpisah. Pengujian fondasi
(`tests/Feature/Support/Branch`) mengisolasi diri dengan `--path` sampai Migration C agar asumsi
"A/B/C terakhir" tetap berlaku di lingkungan uji; kondisi ini **tidak** berlaku di database
development/produksi. Setiap migration modul baru setelah C menambah risiko yang sama.

Kasus uji wajib: Migration A = A1–A6, Migration C = C1–C13, provisioning CLI = P1–P7
(daftar tunggal di `docs/implementation/PHASE-2-ROADMAP.md` §3, slice 2.1).

Pemeriksaan "total akun per role" adalah **pengaman sekali jalan** untuk kondisi yang disetujui
OD-35 (satu Admin dan satu Teknisi yang sudah ada); Migration C hanya dijalankan sekali per
database. Ini **bukan** pembatasan jumlah akun: akun baru tetap dapat dibuat tanpa batas lewat
`nayla:staff-create` (§3), dan selalu langsung memiliki `branch_id` (§7.3 C).

**Pemeriksaan development sebelum migration** (baca saja, tanpa menampilkan hash password):
- tabel `branches` belum ada (kondisi development saat ini), atau bila sudah ada, `NS01` belum ada
  atau sudah ada dengan nama persis dan aktif;
- terdapat **tepat satu** akun `admin` dan **tepat satu** akun `teknisi`, tanpa role lain;
- keduanya **belum memiliki `branch_id`**: kolom `users.branch_id` belum ada, atau bila sudah ada
  nilainya kosong;
- catat `email`, `role`, `is_active`, `updated_at`, dan sidik jari hash password (bukan hash-nya)
  sebagai pembanding.

**Verifikasi development setelah migration:** kedua akun ber-`branch_id` = id cabang `NS01`;
`email`, `password`, `role`, `is_active`, dan `updated_at` identik dengan catatan sebelum migration.

**Urutan deployment:** middleware cabang staf (§7.3 A) menolak akun tanpa cabang. Migration A–C
wajib dijalankan bersamaan dengan rilis kode tersebut; bila kode terpasang sebelum migration,
staf ditolak (gagal tertutup, sesuai tujuan) sampai migration selesai.

### 7.3 Resolver cabang — konteks staf dan konteks publik dipisahkan

Dua resolver terpisah di `app/Support`; aturannya tidak boleh dicampur dalam satu kelas/fungsi.

**A. Konteks staf — `StaffBranchContext`** (pengguna Admin/Teknisi yang sudah login)
- Satu-satunya sumber cabang: `users.branch_id` akun yang login.
- Admin dan Teknisi **wajib** memiliki `branch_id`.
- `branch_id` kosong (NULL) → **akses ditolak**.
- Cabang tidak ditemukan atau nonaktif → **akses ditolak**.
- **Tidak ada fallback** ke "satu-satunya cabang aktif", walaupun V1 hanya memiliki satu cabang.
- Ditegakkan di backend oleh middleware cabang staf pada grup route `/admin/*` dan `/teknisi/*`
  (setelah `auth`, `auth.session`, `role:*`), dan dipakai service yang membutuhkan cabang.
- Penolakan: sesi diakhiri dan pengguna dikembalikan ke `/login` dengan pesan umum (pola yang sama
  dengan akun nonaktif di Fase 1.2); kejadian dicatat di audit log tanpa data sensitif.
- Owner (masa depan, `branch_id` kosong) **tidak** dilayani resolver ini; aksesnya kelak melalui
  permission eksplisit (§4.2). Di luar cakupan V1.

**B. Konteks publik Customer — `PublicBranchContext`** (form konsultasi, tracking publik)
- Memakai **satu-satunya cabang aktif**.
- Tidak ada cabang aktif atau lebih dari satu cabang aktif → **gagal tertutup**: request tidak
  diproses dan tidak ada data yang disimpan.
- `branch_id` (atau kode cabang) dari input form / query string Customer **tidak pernah** dipakai
  sebagai sumber otoritatif.
- Saat multi-cabang, cara memilih cabang untuk proses publik ditentukan OD-04.

**C. Konteks sistem/CLI** (`nayla:staff-create`)
- **Dengan opsi kode cabang** (mis. `--branch=NS01`): kode harus ditemukan **dan** aktif.
  - Kode tidak ditemukan → **gagal**.
  - Cabang nonaktif → **gagal**.
- **Tanpa opsi kode cabang:** pakai satu-satunya cabang aktif; bila jumlah cabang aktif **bukan
  tepat satu** (0 atau lebih dari 1) → **gagal tertutup**.
- Penentuan cabang dilakukan **sebelum** akun dibuat; kegagalan berarti tidak ada akun yang dibuat.
- Akun staf **tidak pernah** dibuat tanpa `branch_id` yang valid.
- Aturan lain `nayla:staff-create` (password tersembunyi, tanpa batas jumlah akun) tetap berlaku.

### 7.4 Aturan lanjutan

1. **Pengisian `branch_id` data baru** selalu dari resolver yang sesuai konteks (§7.3), di
   service/action, tidak pernah dari input form (§4.2).
2. **Isolasi query** disiapkan sebagai mekanisme terpusat di `app/Support` (scope query cabang)
   yang memakai `StaffBranchContext` dan dipakai setiap modul bisnis sejak model pertamanya.
3. **Pengujian:** cabang kedua dibuat **hanya di database test** (factory) untuk membuktikan
   isolasi (§4.5) dan aturan resolver, tanpa UI dan tanpa data cabang kedua di development.
4. **Tidak ada pembatasan "hanya satu cabang" di database.** V1 satu cabang adalah kondisi data,
   bukan constraint, agar ekspansi tidak memerlukan perubahan skema.
5. **Otorisasi tulis model ber-cabang.** Model bisnis memakai trait `BelongsToBranch`
   (`app/Support/Branches`). `branch_id` yang ditulis wajib sama dengan cabang dari konteks
   tepercaya, diputuskan satu kelas (`TrustedBranchResolver`) dengan urutan:
   - sesi staf → `StaffBranchContext` (§7.3 A);
   - proses sistem (CLI/queue/terjadwal) → `SystemBranchContext::run($branch, …)`; cabang dibaca
     ulang dari database dan wajib aktif; ditolak saat runtime bila aplikasi melayani request HTTP
     (hanya proses console);
   - tanpa keduanya (publik) → `PublicBranchContext` (§7.3 B), gagal tertutup bila 0 atau >1 cabang
     aktif.
   `branch_id` non-null bukan bukti otorisasi. Pembacaan publik wajib eksplisit lewat
   `forPublicBranch()`. Tulis massal yang dapat melewati event model atau scope (`insertOrIgnore`,
   `upsert`, `updateOrInsert`, `truncate`, `incrementEach`, update `branch_id`, dsb.) ditolak.
6. **Larangan query yang melewati isolasi cabang.** Di `app/Modules` dan `routes` dilarang
   `DB::table()`, query SQL mentah (`DB::select/insert/update/delete/statement/…`),
   `DB::connection()`, `app('db')`/`resolve('db')`, injeksi `DatabaseManager`/`ConnectionInterface`,
   `->toBase()`, `->getQuery()`, dan `withoutGlobalScope(s)`; Blade view tidak boleh mengakses
   database langsung maupun memakai `SystemBranchContext`. Model untuk tabel
   ber-`branch_id` wajib (§7.1) wajib memakai `BelongsToBranch`; `branch_id` tidak boleh
   `$fillable`. Pengecualian hanya melalui daftar `BYPASS_EXCEPTIONS` beralasan di
   `tests/Unit/Architecture/BranchIsolationArchitectureTest.php`; pengecualian yang menyentuh tabel
   ber-cabang wajib membatasi `branch_id` secara eksplisit. Aturan ini ditegakkan oleh tes tersebut.

## 8. Pembaruan 1 Desember 2026 — tiga toko

Keputusan pemilik:

1. Usaha punya **tiga toko**: NS01 `Nayla Service – Cabang ITC` (aktif), NS02 `Nayla Service – Cabang
   Serpong`, NS03 `Nayla Service – Cabang Cisauk`.
2. NS02 dan NS03 **dibuat nonaktif** lewat `php artisan nayla:branch-create KODE "Nama"` (data, bukan
   migration; database test tetap hanya NS01). Alasan: `PublicBranchContext` gagal tertutup bila cabang
   aktif ≠ 1, dan arah konsultasi publik per cabang (OD-04) belum diputuskan. Akun staf hanya dapat dibuat
   di cabang aktif (`nayla:staff-create`), jadi staf NS02/NS03 menyusul saat aktivasi.
3. Aktivasi NS02/NS03 = keputusan terpisah, sekaligus dengan OD-04 (pilih cabang di konsultasi), OD-05,
   role Owner (OD-08), dan UI pindah cabang.
4. **Stok sparepart per cabang** sejak MVP (OD-06 FINAL sebagian).
5. **Retur ke supplier:** tukar barang baru atau potong nota (OD-36).
6. Cache: setiap data ber-cabang yang di-cache wajib memakai `branch_id` di key (mis.
   `branch:{id}:stock:...`); data global (kategori layanan) boleh key global dengan invalidasi saat simpan.

Kondisi V1 §1 butir 1 dibaca sebagai "satu cabang **aktif**".

## 9. Pembaruan 2 Desember 2026 — inventori dasar & lihat stok lintas cabang

Keputusan pemilik:

1. Katalog sparepart, kategori sparepart, dan model HP **global** (OD-06 opsi a, OD-07); saldo dan ledger
   stok **per cabang** (`stock_balances`, `stock_movements`, `BelongsToBranch`).
2. **Pengecualian isolasi baca yang disetujui:** Admin boleh **melihat** saldo stok tersedia sparepart di
   **semua cabang aktif** (contoh: LCD habis di ITC → terlihat Serpong punya 2). Batasan:
   - hanya baca; semua mutasi tetap ke cabang staf yang login (`TrustedBranchResolver`);
   - hanya angka saldo tersedia per cabang aktif; ledger, alasan, dan petugas cabang lain tidak terlihat;
   - hanya Admin (route `role:admin`); Teknisi hanya cabangnya;
   - satu titik kode: `App\Modules\Inventory\Queries\CrossBranchStock`, terdaftar di
     `BYPASS_EXCEPTIONS` `BranchIsolationArchitectureTest`, diuji `InventoryBasicsTest`.
3. Transfer stok antar cabang: mekanisme FINAL (OD-06) — kirim → terima, dimulai pengirim, form "Bagi stok"
   multi-tujuan; setiap Admin hanya menulis stok cabangnya. Dibangun dalam paket aktivasi cabang.
4. Pemilik akan mengaktifkan semua cabang nanti; sebelum itu pemilih cabang publik (OD-04) wajib dibuat.

