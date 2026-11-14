# ADR-001 — Kesiapan Multi-Cabang dan Isolasi Data per Cabang

- **Status:** Diterima sebagai persyaratan arsitektur. Implementasi ditunda.
- **Tanggal:** 14 November 2026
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
6. Pengelolaan multi-cabang **belum** ada (tidak ada tabel cabang, tidak ada UI cabang).

Akun V1 dibuat lewat provisioning:

```
php artisan nayla:staff-create --role=admin
php artisan nayla:staff-create --role=teknisi
```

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
keputusan di bagian 6 diambil dan rancangan berikut disetujui.

### 4.1 Kolom `branch_id`

- Setiap **tabel akar transaksi** wajib memiliki `branch_id` (foreign key ke tabel cabang,
  `ON DELETE RESTRICT`, ber-index) sejak migration pertamanya, walaupun V1 hanya satu cabang.
  Menambahkannya belakangan berarti mengisi ulang data lama dan berisiko bocor antar-cabang.
- Tabel turunan boleh mewarisi cabang melalui tabel induknya (mis. `order_photos` lewat
  `orders`), **kecuali** tabel yang sering dijumlahkan untuk laporan, yang sebaiknya juga
  menyimpan `branch_id` agar query laporan tidak bergantung pada join panjang.

Usulan klasifikasi tabel (berdasarkan rancangan 22 tabel; final saat migration modul dibuat):

| Kelompok | Tabel | Usulan |
|---|---|---|
| Akar transaksi, wajib `branch_id` | `orders`, `purchases`*, `supplier_returns`*, `stock_movements`, `payments`, `audit_logs` | wajib |
| Turunan pesanan, mewarisi dari `orders` | `order_photos`, `order_assignments`, `order_status_histories`, `order_publications`, `diagnoses`, `diagnosis_versions`, `diagnosis_part_needs`, `quotes`, `quote_decisions`, `device_handovers`, klaim garansi* | lewat `order_id` |
| Akun staf | `users` | `branch_id` nullable: wajib untuk Admin/Teknisi, kosong untuk Owner |
| **Belum diputuskan** (lihat bagian 6) | `customers`, `consultations`, `order_number_sequences`, `spare_parts` dan stoknya, kategori layanan/sparepart, `device_models` | menunggu keputusan |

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

## 5. Dampak pada modul Authentication & Users (nanti, bukan sekarang)

1. Membuat modul cabang (nama usulan: `Branches`) dan tabel cabang.
2. Menambah `users.branch_id` (nullable), mengisi akun V1 ke cabang pertama, lalu
   mewajibkannya untuk Admin/Teknisi.
3. Menambah role `owner` dan model permission.
4. Memperbarui peta dependency di `tests/Unit/Architecture/ModuleDependencyTest.php`
   (modul bisnis → Branches; Branches tidak bergantung ke modul bisnis).

## 6. Keputusan bisnis yang BELUM diambil (perlu jawaban pemilik)

Tidak boleh diputuskan sendiri oleh developer.

1. **Pelanggan:** apakah satu profil pelanggan dipakai bersama semua cabang, atau terpisah per cabang?
2. **Nomor nota:** apakah urutan `NS-YYMM-0001` berjalan per cabang (perlu kode cabang di nomor
   agar tetap unik untuk tracking publik) atau satu urutan untuk semua cabang?
3. **Konsultasi publik:** bagaimana konsultasi diarahkan ke cabang (pelanggan memilih cabang,
   Admin membagi, atau terlihat semua cabang)?
4. **Tracking publik:** apakah halaman tracking menampilkan nama/alamat cabang?
5. **Sparepart dan stok:** katalog sparepart global dengan stok per cabang, atau katalog dan
   stok sepenuhnya per cabang? Apakah ada transfer stok antar-cabang?
6. **Master data:** apakah kategori layanan, kategori sparepart, dan model HP berlaku global
   atau per cabang?
7. **Owner:** daftar permission Owner (hanya melihat, atau juga mengubah/menghapus; apakah
   Owner boleh mencatat transaksi atas nama cabang).
8. **Garansi:** apakah klaim garansi boleh diajukan di cabang yang berbeda dari cabang servis asal?
