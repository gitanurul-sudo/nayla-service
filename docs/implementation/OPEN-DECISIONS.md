# Open Decisions — Nayla Service (Fase 2)

Daftar hal yang **belum diputuskan** atau masih memerlukan validasi teknis sebelum implementasi.
Sumber: SRS v0.6 (§11, §14.5.2–§14.5.3, §16.17–§16.19), ADR-001 §6, dan keputusan pemilik proyek
yang masih tertunda sejak Fase 0.

Aturan (SRS §11.5, §16.18): keputusan FINAL tidak ditanyakan ulang; item PENDING ditampilkan sebagai
pertanyaan jelas; developer boleh memberi rekomendasi, **tidak boleh memutuskan sendiri**.
Kolom "Rekomendasi" hanya usulan.

| Tipe | Arti |
|---|---|
| BISNIS | Perlu keputusan pemilik proyek |
| TECH | Validasi teknis (SRS label TECH); developer mengusulkan, pemilik menyetujui |
| KONFIRMASI | Tafsir atas konflik/celah antara SRS dan keputusan terbaru; perlu konfirmasi |

Kolom **Memblokir** merujuk ke slice di [PHASE-2-ROADMAP.md](PHASE-2-ROADMAP.md).

---

## A. Wajib diputuskan sebelum Slice 1

OD-01, OD-34, dan OD-35 sudah FINAL dan hanya dicatat di bagian D. Fondasi 2.1 tidak memiliki
keputusan pemblokir yang tersisa.

| ID | Tipe | Pertanyaan | Sumber | Memblokir | Opsi | Rekomendasi |
|---|---|---|---|---|---|---|
| OD-02 | BISNIS | Profil pelanggan dipakai bersama semua cabang atau per cabang? | ADR-001 §6.1 | Slice 1 | Bersama / per cabang | Untuk V1 tidak berdampak; tetapkan sebelum migration `customers`. |
| OD-03 | BISNIS | Format nomor nota: `NS-YYMM-0001` (contoh SRS FR-ADM-ORD-04) urutan per cabang (perlu kode cabang) atau satu urutan global? Reset per bulan? | FR-ADM-ORD-04, §9.1, ADR-001 §6.2 | Slice 1 | (a) `NS-YYMM-0001` global, reset bulanan; (b) dengan kode cabang (cabang pertama `NS01`, OD-34) | (a) untuk V1; kolom `order_number_sequences` tetap memungkinkan penambahan kode cabang. |
| OD-10 | TECH | **Spesifikasi foto**: format, ukuran maksimum, jumlah per tahap (penerimaan wajib, diagnosis, proses, setelah perbaikan, konsultasi), kompresi, retensi. | §14.2.6, TECH-04, §16.19; keputusan Fase 0 #8 ("jangan asumsikan") | Slice 1, 2, 3 | — | Usulan Fase 0 (belum disetujui): JPG/JPEG/PNG ≤ 5 MB (sama dengan validasi konsultasi saat ini dan §9.3); konsultasi 1; penerimaan 1–5 (wajib ≥1); diagnosis/proses/setelah 0–5; tanpa kompresi V1; tanpa penghapusan otomatis; disk privat. |
| OD-12 | BISNIS | DEC-18 nomor alternatif: setelah v0.6 menghapus kewajiban link persetujuan, apakah nomor alternatif per pesanan (nama + nomor) tetap disimpan saat penerimaan? | §14.2.4, DEC-18, AT-21; keputusan Fase 0 #7 | Slice 1 | Simpan nomor (+nama) alternatif opsional di pesanan / tidak | Simpan opsional di pesanan (nomor + nama penerima), tanpa menimpa nomor utama pelanggan — AT-21 tetap berlaku di SRS. |
| OD-14 | TECH | Akses perangkat: enkripsi & pengelolaan kunci (cast terenkripsi Laravel memakai `APP_KEY`; rotasi kunci membuat data lama tak terbaca), format penyimpanan pola, pencatatan setiap "lihat rahasia", pemicu penghapusan (serah terima / pengembalian). | §14.2.1, §16.12, OPEN-01 (TECH) | Slice 1 | — | Cast `encrypted` + kolom terpisah metode/nilai; pola disimpan sebagai urutan titik (terenkripsi); endpoint "lihat" mencatat audit tanpa nilai; penghapusan dalam transaksi serah terima; dokumentasikan larangan rotasi `APP_KEY` tanpa re-enkripsi. |
| OD-22 | KONFIRMASI | Requirement per-teknisi (FR-TEK-DSH-01, FR-TEK-ANT-02/12, AT-04, AT-05, AT-16: "hanya pekerjaan yang ditugaskan kepadanya") dengan **satu akun Teknisi** V1 (§16.3). | §6.1, §6.2, §16.3, keputusan V1 | Slice 1 (penugasan), Slice 3 | (a) V1: isolasi per role **dan per cabang** (OD-01 FINAL) — akun Teknisi melihat pesanan cabangnya yang memiliki penugasan aktif; tidak ada isolasi per individu. (b) Penugasan ke "nama teknisi" opsional (OD-21) hanya sebagai keterangan. | (a), sesuai §16.3 ("identitas teknisi individual tidak boleh menjadi syarat"). Test AT-04 ditulis ulang sebagai: Admin-only actions ditolak untuk Teknisi + pesanan tanpa penugasan tidak muncul di antrean. |

## B. Diperlukan sebelum slice terkait

| ID | Tipe | Pertanyaan | Sumber | Memblokir | Rekomendasi |
|---|---|---|---|---|---|
| OD-04 | BISNIS | Bagaimana konsultasi publik diarahkan ke cabang (pilih cabang, dibagi Admin, terlihat semua)? | ADR-001 §6.3 | Slice 2 | V1: satu cabang otomatis; pilihan cabang ditunda. |
| OD-05 | BISNIS | Apakah tracking publik menampilkan nama/alamat cabang? | ADR-001 §6.4 | Slice 4 | Tidak berdampak V1. |
| OD-06 | BISNIS | Katalog sparepart global dengan stok per cabang, atau sepenuhnya per cabang? Transfer stok antar-cabang? | ADR-001 §6.5 | Slice 5 | Tetapkan sebelum migration `spare_parts`. |
| OD-07 | BISNIS | Kategori layanan, kategori sparepart, model HP: global atau per cabang? | ADR-001 §6.6 | Slice 1 (kategori layanan), Slice 5 | — |
| OD-08 | BISNIS | Permission Owner. | ADR-001 §6.7 | Tidak memblokir V1 | Ditunda sampai multi-cabang. |
| OD-09 | BISNIS | Klaim garansi lintas cabang? | ADR-001 §6.8 | Slice 7 (masa depan) | Tidak berdampak V1. |
| OD-11 | BISNIS | **Dasar tanggal Laba Kotor:** §15.3 "tanggal pesanan dinyatakan **selesai dikerjakan**" vs §16.13 tabel "Tanggal **pesanan selesai**" (yang menurut §7.1/FR-ADM-STS-11 berarti lunas + diserahkan). | §15.3, §16.13, AT-35; keputusan Fase 0 #7 | Slice 8 (dan kolom di Slice 5/6) | Usulan Fase 0: tanggal perbaikan teknis selesai (`technical_done_at`) karena §15.1 dan §15.3 konsisten menyebut "selesai dikerjakan". Belum disetujui. |
| OD-13 | TECH | Field estimasi teknisi (biaya sparepart, biaya jasa, total, durasi) — kolom di `diagnosis_versions` atau struktur lain. | §6.3.3 (OPEN-02 rancangan), TECH-03 | Slice 3 | Kolom `estimated_parts_cost`, `estimated_service_cost` (DECIMAL 12,2, nullable) + `estimated_duration` (teks) di `diagnosis_versions`; total dihitung, tidak disimpan. |
| OD-15 | BISNIS | Daftar awal Model HP dan kategori layanan/sparepart (SRS §16.17 menutup keputusan, tetapi isinya tidak tercantum). | OPEN-08, §14.4.1–§14.4.2, §16.17 | Slice 1 (kategori layanan), Slice 5 | Boleh mulai kosong (katalog bertahap, DEC-26); Admin mengisi lewat CRUD. Perlu konfirmasi bahwa seeder data awal tidak diperlukan. |
| OD-16 | BISNIS | Supplier: master tabel atau teks bebas? (§16.9 "supplier jika tersedia") | §16.9 | Slice 5, 7 | Teks bebas opsional pada V1. |
| OD-17 | TECH | Stok rusak & stok dalam proses retur: kolom saldo terpisah atau diturunkan dari ledger. | §14.4.5, §16.9 | Slice 5, 7 | Ledger dengan "lokasi/status stok" (tersedia, rusak, retur) + saldo cache per status, dikunci saat mutasi. |
| OD-18 | BISNIS | Pilihan dropdown masa garansi per komponen (LCD standar 7 hari, bisa diperpanjang, mis. 30 hari). | §14.3.2, §16.11 | Slice 7 | — |
| OD-19 | BISNIS | Format kode konsultasi; apakah setiap upaya kontak (klik ulang) disimpan sebagai riwayat? | §16.8 | Slice 2 | Kode `KS-YYMM-0001`; riwayat upaya kontak disimpan (tabel kecil), status tidak kembali ke Belum Dihubungi. |
| OD-20 | KONFIRMASI | Modul pemilik company profile/beranda publik (tidak termasuk 14 modul §16.2). | §16.2, FR-PUB-01 | Tidak memblokir | Tetap di `app/Http/Controllers` (halaman presentasi statis) dan perbaiki namespace saat disentuh; atau ditempatkan di Tracking. |
| OD-21 | BISNIS | Daftar nama teknisi opsional (§16.3) perlu dibuat pada V1 (satu akun Teknisi)? | §16.3, §16.16 #9 | Slice 1, 3, 5 | Tabel kecil nama teknisi + kolom opsional pada penugasan/diagnosis/pemakaian; tidak menghambat penyimpanan jika kosong. |
| OD-23 | KONFIRMASI | §16.7/FR-ADM-STS-04: Admin dapat mengisi/melanjutkan draft diagnosis, sedangkan keputusan Fase 1.2 (C7) melarang Admin membuka halaman `/teknisi/*`. | §16.7, keputusan Fase 1.2 | Slice 3 | Form diagnosis Admin disediakan di halaman Admin (Update Status/detail pesanan) memakai data diagnosis yang sama; `/teknisi/*` tetap tertutup bagi Admin. |
| OD-25 | BISNIS/TECH | Ekspor Excel & PDF (FR-ADM-REP-07) membutuhkan package baru (dilarang tanpa persetujuan). UI saat ini "Ekspor CSV". | FR-ADM-REP-07 | Slice 8 | Setujui package (mis. untuk XLSX dan PDF) atau mulai dengan CSV sebagai tahap awal. |
| OD-26 | TECH | Notifikasi in-app ke Admin saat diagnosis dikirim (§6.3.5). | §6.3.5 | Slice 3 | Indikator berbasis query (jumlah diagnosis `menunggu_review`) di menu Update Status; tanpa websocket. |
| OD-29 | TECH | Rancangan data Repairs: penanda mulai/selesai perbaikan teknis, laporan kerusakan tambahan (§16.6). | §16.6, FR-TEK-DSH-03/08 | Slice 5, 8 | Kolom waktu pada pesanan/penugasan (`repair_started_at`, `technical_done_at`) + catatan kerusakan tambahan yang memicu versi penawaran baru. Terkait OD-11. |
| OD-32 | KONFIRMASI | Tracking hanya dengan nomor nota (FR-PUB-07), sementara nomor berurutan (`NS-YYMM-0001`) mudah ditebak sehingga status pesanan orang lain dapat dilihat. | FR-PUB-07, §9.3 | Slice 4 | Tetap sesuai SRS + throttle + tampilkan data minimal (tanpa nama lengkap/WA). Verifikasi tambahan (mis. 4 digit akhir WA) adalah requirement baru → perlu change request bila diinginkan. |
| OD-33 | KONFIRMASI | Tombol setuju/tolak penawaran di halaman cek status pelanggan berasal dari alur token yang sudah tidak wajib (§16.5). | §16.5, §16.16 #4 | Slice 4 | Sembunyikan/hapus saat Tracking dikerjakan (perubahan frontend perlu persetujuan). |

## C. Konfigurasi & deployment

| ID | Tipe | Pertanyaan | Sumber | Memblokir | Rekomendasi |
|---|---|---|---|---|---|
| OD-24 | TECH | Ubah `.env` `SESSION_DRIVER=database` (SRS §2.2; tabel `sessions` sudah ada). Queue sudah `database`. | §2.2 | Tidak memblokir | Ubah setelah disetujui. |
| OD-27 | TECH | Hosting, lokasi backup terenkripsi, jadwal, otomasi, prosedur restore (30 harian, 12 bulanan). | §16.14, §16.19 | Fase deployment | — |

## D. Keputusan FINAL Fase 2

### OD-01 — Fondasi cabang sejak V1 (FINAL, 14 November 2026)

| Aspek | Keputusan |
|---|---|
| Tabel `branches` | Dibuat sejak V1; V1 hanya **satu cabang aktif**. |
| `branch_id` | Disiapkan pada tabel yang relevan (lihat tabel di bawah). |
| UI cabang | Tidak dibuat. |
| Role Owner | Tidak dibuat (DEC-15 tetap berlaku). |
| Fitur multi-cabang | Tidak diimplementasikan (tanpa pemilihan/pindah cabang, tanpa laporan lintas cabang). |
| Akun | Admin dan Teknisi tetap masing-masing satu akun pada V1; jumlah akun tidak dibatasi sistem. |
| Lokasi kode | `app/Support` (komponen lintas modul yang disetujui Fase 0 #2); tidak menambah modul ke-15 (ARCH-01). Didaftarkan di `ModuleDependencyTest::TABLE_OWNERS` sebagai milik `Support` saat migration dibuat. |
| Konsistensi SRS v0.6 | Satu database & satu deployment (§16.2); perubahan rancangan 22 tabel dicatat dengan alasan (§16.18); kebutuhan baru sebagai change request ADR-001 (§16.19). |

**Tabel yang membutuhkan `branch_id`** (alasan lengkap: ADR-001 §7.1):

| `branch_id` | Tabel |
|---|---|
| Wajib | `orders`, `payments`, `stock_movements`, `purchases`*, `supplier_returns`*, `consultations` |
| Nullable | `users` (Owner kelak tanpa cabang), `audit_logs` (aksi tanpa konteks cabang) |
| Mewarisi dari induk (tanpa kolom) | `order_photos`, `order_assignments`, `order_status_histories`, `order_publications`, `device_handovers`, `diagnoses`, `diagnosis_versions`, `diagnosis_part_needs`, `quotes`, `quote_decisions`, item pembelian/retur*, garansi* |
| Tergantung keputusan | `customers` (OD-02), `order_number_sequences` (OD-03), `spare_parts` & saldo stok (OD-06), kategori & `device_models` (OD-07) |
| Tidak perlu | tabel bawaan Laravel |

**Strategi inisialisasi cabang pertama** (spesifikasi tunggal: ADR-001 §7.2–§7.4):
1. Migration A `create_branches_table` — aturan: OD-34 di bawah.
2. Migration B `add_branch_id_to_users_table` — struktur `users` saja (kolom nullable + foreign
   key + index), tanpa mengubah data akun.
3. Migration C `assign_existing_staff_to_first_branch` — aturan: OD-35 di bawah.
4. `nayla:staff-create` mengisi `branch_id` akun baru lewat konteks sistem/CLI: kode cabang
   eksplisit harus ditemukan dan aktif (tidak ditemukan/nonaktif → gagal); tanpa opsi → satu-satunya
   cabang aktif, gagal tertutup bila jumlah cabang aktif bukan tepat satu; akun tidak pernah dibuat
   tanpa `branch_id` valid.
5. Dua resolver terpisah di `app/Support` (ADR-001 §7.3):
   - **Konteks staf** (`StaffBranchContext`): cabang hanya dari `users.branch_id`; Admin/Teknisi
     wajib memiliki `branch_id`; NULL, cabang tidak ditemukan, atau nonaktif → akses ditolak;
     **tanpa fallback** ke satu-satunya cabang aktif.
   - **Konteks publik Customer** (`PublicBranchContext`): satu-satunya cabang aktif; 0 atau >1 →
     gagal tertutup; `branch_id` dari input Customer tidak pernah otoritatif.
6. `branch_id` data baru selalu dari resolver yang sesuai konteks, tidak dari input form; scope
   query cabang terpusat memakai konteks staf.
7. Cabang kedua hanya dibuat di database test untuk membuktikan isolasi dan aturan resolver.
8. Tidak ada constraint "hanya satu cabang" di database.

### OD-34 — Identitas cabang pertama (FINAL, 14 November 2026)

| Atribut | Nilai |
|---|---|
| Nama | `Nayla Service – Cabang ITC` (ditulis persis, termasuk tanda pisah "–") |
| Kode | `NS01` (unik; dipakai untuk mencari cabang, bukan `id`) |
| Status | Aktif |

**Aturan Migration A** (ADR-001 §7.2):

| Kondisi | Tindakan |
|---|---|
| `NS01` belum ada | Sisipkan dengan nama, kode, dan status di atas. |
| `NS01` ada, nama persis dan aktif | Tidak ada perubahan (idempoten). |
| `NS01` ada, nama berbeda (termasuk beda huruf besar/kecil atau "-" vs "–") | **Gagal** dengan pesan jelas; data cabang tidak diubah. |
| `NS01` ada, nonaktif | **Gagal** dengan pesan jelas; status tidak diubah. |

Perbandingan nama dilakukan ketat di PHP (bukan collation MySQL yang tidak peka huruf besar/kecil).

Catatan keterkaitan: bila OD-03 kelak memilih nomor nota per cabang, kode `NS01` menjadi kandidat
penanda cabang di nomor nota. OD-03 tetap terbuka; OD-34 tidak memutuskan format nomor nota.

### OD-35 — Migrasi akun staf ke cabang `NS01` (FINAL, 14 November 2026)

**Disetujui:** tambah `users.branch_id`; hubungkan akun Admin dan akun Teknisi yang sudah ada ke
cabang `NS01`. Email, password, role, `is_active`, dan `updated_at` dipertahankan persis. Akun
tidak dibuat ulang, tidak dihapus, dan kredensial tidak diganti.

**Aturan keamanan migration** (wajib, ADR-001 §7.2 Migration C):

| Aturan | Penerapan |
|---|---|
| Validasi dulu, baru menulis | Semua pemeriksaan selesai sebelum update pertama; satu transaksi; baris `users` dibaca dengan lock. |
| Aman untuk development dan testing | Database baru/test (total 0 akun per role) → tidak ada yang diubah, migration berhasil. |
| Tanpa ID hardcoded | Cabang dicari dengan kode `NS01` (harus ada, aktif, nama persis); akun dicari dengan `role`. |
| Hitung **total** akun per role | Untuk `admin` dan `teknisi`, hitung seluruh akun pada role tersebut, termasuk yang sudah ber-`branch_id`. |
| Total 0 | Lewati. |
| Total tepat 1 | `branch_id` NULL → isi `NS01`; sudah `NS01` → tidak diubah; cabang lain → **gagal**. |
| Total lebih dari 1 | **Gagal**, walaupun sebagian atau seluruh akun sudah `NS01`. |
| Role tak dikenal | Akun dengan role selain `admin`/`teknisi` → **gagal**. |
| Gagal dengan pesan jelas | Pesan menyebut penyebab, role, dan jumlah akun per kategori `branch_id` (kosong / `NS01` / lain), tanpa email lengkap atau hash password. Tidak ada satu pun akun yang diubah. |
| Hanya `branch_id` yang berubah | Update kolom `branch_id` saja lewat query builder per primary key dengan syarat `branch_id IS NULL`, tepat satu baris per update (tanpa Eloquent, sehingga `updated_at` tidak berubah). `email`, `password`, `role`, `is_active`, `updated_at` dibandingkan sebelum/sesudah; selisih → rollback + gagal. |
| DDL terpisah dari data | Kolom ditambahkan di Migration B; pengisian di Migration C (MySQL melakukan implicit commit pada `ALTER TABLE`). |
| Bukan pembatasan jumlah akun | Pemeriksaan "total akun per role" hanya pengaman sekali jalan untuk kondisi yang disetujui (Migration C dijalankan sekali per database); `nayla:staff-create` tetap tanpa batas (ADR-001 §3) dan selalu mengisi `branch_id`. |

**Kasus uji:** C1–C13 (PHASE-2-ROADMAP.md §3, slice 2.1). **Pemeriksaan development sebelum dan
sesudah migration:** ADR-001 §7.2.

**Akses staf setelah fondasi:** akun Admin/Teknisi tanpa cabang valid ditolak oleh konteks staf
(ADR-001 §7.3 A); karena itu migration A–C dijalankan bersamaan dengan rilis kode fondasi.

## E. Sudah diputuskan sebelumnya (jangan ditanyakan ulang)

Referensi singkat agar tidak dibuka kembali: **OD-01, OD-34, OD-35 (bagian D)**; DEC-01..DEC-34; OPEN-01/03/07/08/09 CLOSED untuk
bisnis (§16.17); APPROVAL-01 (keputusan manual, tanpa token wajib); CONSULT-01; TECH-ACCOUNT-01;
ARCH-01; Laba Kotor rumus (§15, hanya **tanggal** yang terbuka di OD-11); keputusan V1 pemilik
(satu cabang, satu Admin, satu Teknisi, tanpa Owner, tanpa UI multi-cabang, login staf tidak
ditampilkan publik, logout ke beranda); Quote di modul Diagnosis; serah terima & kategori layanan
di Orders; Dashboard Admin di Reports; Dashboard/Antrean Teknisi di Repairs.
