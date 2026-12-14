# Open Decisions — Nayla Service

Register keputusan lintas fase: hal yang **belum diputuskan**, yang sudah FINAL, dan rekomendasi
lama yang sudah tidak berlaku. Sumber: SRS v0.6 (§11, §14.5.2–§14.5.3, §16.17–§16.19), ADR-001 §6,
dan keputusan pemilik proyek (Fase 0 s.d. 16 November 2026). Perubahan alur hasil uji coba toko
(10 Desember 2026) tercatat sebagai **CR-UJI-1..8** di bagian G.

Aturan (SRS §11.5, §16.18): keputusan FINAL tidak ditanyakan ulang; item OPEN ditampilkan sebagai
pertanyaan jelas; developer boleh memberi rekomendasi, **tidak boleh memutuskan sendiri**.
Kolom "Rekomendasi" hanya usulan.

**Satu status definitif per OD.** Setiap ID OD muncul tepat satu kali sebagai baris atau bagian aktif:

| Status | Arti |
|---|---|
| OPEN | Belum diputuskan |
| FINAL | Diputuskan pemilik; tidak ditanyakan ulang (bagian D) |
| FINAL sebagian | Sebagian sudah FINAL; hanya bagian bertanda **OPEN** yang masih menunggu keputusan |
| Bisnis FINAL, teknis OPEN | Kebijakan bisnis FINAL; validasi teknis (label TECH) masih menunggu persetujuan |
| DITUNDA | Diputuskan untuk tidak dikerjakan sekarang |

Rekomendasi lama yang sudah tidak berlaku hanya ada di bagian F dengan label **HISTORICAL /
SUPERSEDED**, terpisah dari keputusan aktif.

| Tipe | Arti |
|---|---|
| BISNIS | Perlu keputusan pemilik proyek |
| TECH | Validasi teknis (SRS label TECH); developer mengusulkan, pemilik menyetujui |
| KONFIRMASI | Tafsir atas konflik/celah antara SRS dan keputusan terbaru; perlu konfirmasi |

Kolom **Memblokir** merujuk ke slice di [PHASE-2-ROADMAP.md](PHASE-2-ROADMAP.md) atau sub-slice
Fase 3.2 di [PHASE-3.2-ORDERS-SPEC.md](PHASE-3.2-ORDERS-SPEC.md) §8. Keputusan rinci Fase 3.2
(D1–D15, G1–G14 beserta sufiks, N1–N4, H1–H3a, RP-1/RP-2, PRIO-1/PRIO-1a, O5–O8, AR-1..4, T1–T5, TS-1..3) tercatat di
PHASE-3.2-ORDERS-SPEC.md §1; dokumen ini hanya memetakannya ke ID OD. ID kanonik dan pemetaan label
lama (huruf tunggal A–O, OD-A/B/C, konflik K1–K8 → KS-1..8, C1/C2 → RP-1/RP-2, P1 → PRIO-1,
C7 Fase 1.2 → F1.2-C7) ada di PHASE-3.2-ORDERS-SPEC.md §0.

---

## A. Sisa keputusan penerimaan pesanan (Fase 3.2)

OD-02, OD-03, dan OD-22 sudah FINAL dan dicatat di bagian D. Tabel ini hanya memuat OD penerimaan
pesanan yang sebagian masih OPEN.

| ID | Status | Tipe | Keputusan / pertanyaan | Sumber | Memblokir | Rekomendasi (hanya untuk bagian OPEN) |
|---|---|---|---|---|---|---|
| OD-10 | FINAL sebagian | TECH | **FINAL:** foto penerimaan ~~wajib 1–5~~ **opsional 0–5 (CR-UJI-3, 10 Des 2026)**, JPG/JPEG/PNG, ≤ 5 MB per foto, disk privat; foto penerimaan awal tidak boleh dihapus atau diganti; foto tambahan boleh ditambahkan setelah pesanan dibuat dan dibedakan dari foto awal (D2, G14). **OPEN:** (1) batas total foto setelah foto tambahan (O5); (2) siapa yang menambah foto tambahan dan tahapnya (G14a); (3) aturan foto tahap diagnosis/proses/setelah perbaikan; (4) foto konsultasi — **FINAL 2 Des 2026:** opsional maks 1, JPG/JPEG/PNG ≤ 5 MB, disk privat, hanya Admin cabang, `no-store`; (5) kompresi dan retensi. | §14.2.6, TECH-04, §16.19 | 3.2.5 (1–2); Slice 2, 3, 5 (3–5) | (1) maks 5 per unggahan, total tahap penerimaan maks 15; (2) Admin saja, tahap `penerimaan`; (3) 0–5 per tahap, format sama; (4) 1 foto, JPG/JPEG/PNG ≤ 5 MB; (5) tanpa kompresi V1, tanpa penghapusan otomatis. |
| OD-12 | FINAL sebagian | BISNIS | **FINAL:** nomor alternatif opsional, per pesanan, bukan nomor antrean, tidak mengubah nomor utama profil (D4). **OPEN:** apakah nama kontak alternatif disimpan (G8). | §14.2.4, DEC-18, AT-21 | 3.2.3 | Simpan nama opsional, hanya bila nomor alternatif diisi. |
| OD-14 | Bisnis FINAL, teknis OPEN | TECH | **FINAL (G1, 16 Nov 2026):** PIN/password/pola disimpan **terenkripsi pada pesanan**, bukan pada profil pelanggan; tanpa plaintext di database; disembunyikan secara default; hanya Admin cabang pesanan dan akun Teknisi dengan penugasan aktif pada pesanan itu di cabangnya (D5, AR-4) yang boleh melihat; akses setelah penugasan berakhir = G1b OPEN (matriks final: PHASE-3.2-ORDERS-SPEC.md §5); nilai rahasia tidak boleh masuk log, notifikasi, atau riwayat aktivitas; dihapus saat pesanan `selesai` atau `dibatalkan`. Menggantikan D3/D15. Peristiwa akses tetap dicatat **tanpa nilai** sebagai audit keamanan terpisah dari riwayat aktivitas pengguna (§16.12; spesifikasi §2.6). **OPEN:** G1a (pilihan metode akses SRS §14.2.1 dan "tidak bersedia" §16.12), G1b (akses detail/foto/nilai dan isi riwayat setelah penugasan berakhir; spesifikasi §2.11), TS-1 (representasi pola), TS-2 (ciphertext, kunci, retensi backup, penghapusan aman — mengosongkan ciphertext di DB **tidak** menghapus salinan backup; spesifikasi §4.9), TS-3 (rancangan audit keamanan tanpa nilai). | §14.2.1, §16.12, OPEN-01 (TECH), FR-ADM-ORD-03 | 3.2.3–3.2.7 | PHASE-3.2-ORDERS-SPEC.md §1.5, §2.11, §4.9 (G1a, G1b, TS-1, TS-2, TS-3). |

## B. Diperlukan sebelum slice terkait

| ID | Status | Tipe | Pertanyaan | Sumber | Memblokir | Rekomendasi |
|---|---|---|---|---|---|---|
| OD-04 | FINAL (2 Des 2026) | BISNIS | Bagaimana konsultasi publik diarahkan ke cabang (pilih cabang, dibagi Admin, terlihat semua)? | ADR-001 §6.3 | Slice 2 | **FINAL V1:** otomatis ke satu-satunya cabang aktif (`PublicBranchContext`); hanya Admin cabang itu yang melihat. **DECIDED paket aktivasi (keputusan 1a):** pilihan toko wajib di form konsultasi (hanya cabang aktif, nama + alamat; otomatis bila 1 cabang aktif); konsultasi ke Admin toko terpilih. Aktivasi lewat `php artisan nayla:branch-activate NSdd` (wajib alamat + Admin aktif; `--deactivate` ditolak bila ada pesanan berjalan / transfer dalam perjalanan; keputusan 4a); role Owner = slice terpisah. **Diimplementasikan Slice 9B.** |
| OD-05 | FINAL (2 Des 2026) | BISNIS | Halaman cek status menampilkan **nama toko + alamat** cabang pemilik nota (`branches.address`, diisi `nayla:branch-address`). | ADR-001 §6.4 | Slice 4 | Diimplementasikan Slice 4. |
| OD-06 | FINAL sebagian | BISNIS | **FINAL (1 Des 2026):** MVP stok sparepart **per cabang** (saldo dan mutasi stok wajib `branch_id`). **FINAL (2 Des 2026):** katalog sparepart **global**; Admin boleh **melihat** stok semua cabang aktif (baca saja, ADR-001 §9). **FINAL mekanisme transfer (2 Des 2026):** dua langkah kirim → terima (stok pengirim berkurang saat kirim, status dalam perjalanan; penerima klik Terima; pengirim boleh Batalkan sebelum diterima → stok kembali); dimulai cabang pengirim (koordinasi lewat WA); form "Bagi stok" untuk banyak tujuan sekaligus (barang datang di satu toko lalu dibagi). Tiap Admin hanya mengubah stok cabangnya sendiri. **Harga modal (2 Des 2026, keputusan 2a):** barang membawa harga modal terakhir pengirim; saat diterima, harga modal terakhir penerima diganti nilai itu. **Diimplementasikan Slice 9A** (`stock_transfers` data dua cabang via `TransferBoard`, tanpa BelongsToBranch). | ADR-001 §6.5, §8 | Slice 5 | Katalog global + saldo per cabang (satu nama barang, stok terpisah tiap toko); transfer ditunda. Tetapkan sebelum migration `spare_parts`. |
| OD-36 | FINAL | BISNIS | **Retur sparepart ke supplier (1 Des 2026):** penyelesaian retur ada dua pilihan — **tukar barang baru** (supplier mengganti barang) atau **potong nota** (uang kembali / pengurangan tagihan). Rancangan tabel dan alur stok = Slice 7. | Keputusan pemilik; ADR-001 §8 | Slice 7 | `supplier_returns.resolution` enum `tukar_barang` / `potong_nota`; stok retur mengikuti OD-17. |
| OD-07 | FINAL (2 Des 2026) | BISNIS | **FINAL:** kategori layanan global (D6); kategori sparepart dan model HP **global**, dikelola Admin, dinonaktifkan bukan dihapus. | ADR-001 §6.6 | Slice 5 | — |
| OD-08 | DECIDED (2 Des 2026) | BISNIS | Permission Owner. | ADR-001 §6.7 | Slice 10 | Keputusan 1a 2a 3a 4b 5a: akun Owner khusus tanpa cabang; MELIHAT semua cabang (ringkasan gabungan + per cabang, ekspor, Audit Log semua cabang), kelola akun toko & aktivasi cabang dari web (10B); TIDAK mengerjakan pesanan (tulis data ber-cabang ditolak lewat `OwnerBranchContext`); akun toko dipakai bersama (1 Admin + 1 Teknisi per toko) sehingga tanpa fitur pindah cabang; login email+password, 2FA di hardening. **10A + 10B diimplementasikan.** |
| OD-09 | DECIDED | BISNIS | Klaim garansi lintas cabang? | ADR-001 §6.8 | Slice 7B, 9B | 2 Des 2026: V1 hanya di cabang nota asal. **Paket aktivasi (keputusan 3a):** boleh lintas cabang — nota klaim dibuat di cabang penerima, item garansi asal dibaca saja, "Klaim ke-N" dihitung semua cabang, biaya sparepart ditanggung cabang yang mengerjakan. **Diimplementasikan Slice 9B** (nota asal dicari lewat nomor nota untuk pelanggan yang sama; `WarrantySourceLookup` + `CrossBranchWarranty`, pengecualian isolasi terdaftar). |
| OD-11 | DECIDED (2 Des 2026) | BISNIS | **Dasar tanggal Laba Kotor:** §15.3 "tanggal pesanan dinyatakan **selesai dikerjakan**" vs §16.13 tabel "Tanggal **pesanan selesai**" (yang menurut §7.1/FR-ADM-STS-11 berarti lunas + diserahkan). | §15.3, §16.13, AT-35; keputusan Fase 0 #7 | Slice 8 (dan kolom di Slice 5/6) | **Diputuskan pemilik: tanggal pesanan Selesai** (lunas + diserahkan, riwayat status ke `selesai`). Pemasukan Kas tetap per tanggal bayar. |
| OD-13 | FINAL (2 Des 2026) | TECH | Estimasi teknisi = **satu angka final** (`diagnosis_versions.estimated_total`, Rupiah bulat, sudah termasuk jasa; tanpa pemisahan biaya jasa) + `estimated_duration` (teks). Kebutuhan sparepart dipilih dari katalog (stok cabang terlihat, stok 0 boleh, label Habis) atau nama manual "belum ada di katalog" (`diagnosis_part_needs`); tidak memotong stok. | §6.3.3, TECH-03 | Slice 3A | Diimplementasikan Slice 3A. |
| OD-15 | FINAL sebagian | BISNIS | **FINAL:** katalog kategori layanan boleh mulai kosong, diisi Admin lewat CRUD (D6); diimplementasikan di Fase 3.2.2 tanpa seeder (menunggu persetujuan final dan commit). **FINAL (2 Des 2026):** kategori sparepart diisi daftar awal (Baterai, LCD/Layar, Konektor Cas, Kamera, Speaker/Mic, Tombol, Mesin/IC, Lainnya) lewat migration; model HP dan sparepart mulai kosong. | OPEN-08, §14.4.1–§14.4.2, §16.17 | Slice 5 | Boleh mulai kosong (katalog bertahap, DEC-26). |
| OD-16 | FINAL (2 Des 2026) | BISNIS | **Master supplier** (tabel `suppliers`, GLOBAL dipakai 3 toko): nama unik, telepon, alamat, catatan; dinonaktifkan bukan dihapus. Supplier di pembelian opsional. | §16.9 | Slice 5, 7 | Diimplementasikan Slice 5A. |
| OD-17 | FINAL (2 Des 2026) | TECH | Saldo **rusak** terpisah (`stock_balances.damaged`) + ledger mencatat `damaged_quantity/damaged_after`. Jenis: Tandai rusak (tersedia → rusak), Buang barang rusak (rusak −). Stok rusak tidak bisa dipakai; retur supplier (Slice 7) mengambil dari stok rusak. | §14.4.5, §16.9 | Slice 5, 7 | Diimplementasikan Slice 5A. |
| OD-18 | DECIDED | BISNIS | Pilihan dropdown masa garansi per komponen. | §14.3.2, §16.11 | Slice 7B | 2 Des 2026: default per kategori sparepart; dropdown Tanpa/7/14/30/60/90 hari per item + garansi jasa. |
| OD-19 | FINAL (2 Des 2026) | BISNIS | Format kode konsultasi; apakah setiap upaya kontak (klik ulang) disimpan sebagai riwayat? | §16.8 | Slice 2 | Kode `KS-{kode cabang}-YYMM-0001` (mis. `KS-NS01-2612-0001`), reset bulanan WIB; setiap klik "Hubungi via WhatsApp" disimpan di `consultation_contact_attempts` (waktu + Admin); status tidak kembali ke Belum Dihubungi. |
| OD-20 | OPEN | KONFIRMASI | Modul pemilik company profile/beranda publik (tidak termasuk 14 modul §16.2). | §16.2, FR-PUB-01 | Tidak memblokir | Tetap di `app/Http/Controllers` (halaman presentasi statis) dan perbaiki namespace saat disentuh; atau ditempatkan di Tracking. |
| OD-21 | DITUNDA | BISNIS | Daftar nama teknisi opsional (§16.3) pada V1. **Ditunda** oleh keputusan D8 (16 Nov 2026): akun Teknisi tetap bersama; sistem tidak mengklaim identitas teknisi individual. | §16.3, §16.16 #9 | — | Dibuka kembali hanya dengan keputusan baru pemilik. |
| OD-23 | FINAL (2 Des 2026) | KONFIRMASI | Admin mengisi diagnosis yang sama dari halaman Admin (`/admin/pesanan/{order}/diagnosis`), bukan membuka `/teknisi/*` (F1.2-C7 tetap). Konflik simpan bersamaan dicegah `lock_version` (yang kedua diminta muat ulang; autosave → 409). Draft ditimpa; versi bernomor dibuat saat Kirim dan saat Admin mengoreksi; versi lama tidak dihapus. Admin dapat Setujui, Minta Revisi (catatan wajib), atau membuka lagi yang sudah Disetujui. Diagnosis hanya saat pesanan Dalam Pemeriksaan; status pesanan tidak diubah diagnosis. **Diubah CR-UJI-5 dan 6 (10 Des 2026, OPEN-DECISIONS bagian G).** Mulai Diagnosis kini memindahkan Baru Dicatat → Dalam Pemeriksaan; pesanan Ditunggu boleh dicatat keputusan pelanggan langsung tanpa review Admin. Badge antrean review dipolling 60 detik dan berhenti saat tab tersembunyi; autosave 30 detik hanya bila ada perubahan dan tab terlihat; foto diagnosis 0–5. | §16.7, F1.2-C7 | Slice 3A | Diimplementasikan Slice 3A. |
| OD-25 | DECIDED (2 Des 2026) | BISNIS/TECH | Ekspor Excel & PDF (FR-ADM-REP-07) membutuhkan package baru (dilarang tanpa persetujuan). UI saat ini "Ekspor CSV". | FR-ADM-REP-07 | Slice 8 | **Tanpa package baru:** ekspor CSV (dibuka Excel) + halaman cetak untuk PDF via browser; inventori diekspor terpisah. **Pengecualian disetujui (3 Des 2026, Slice 11A):** `pragmarx/google2fa` + `bacon/bacon-qr-code` untuk 2FA Owner. |
| OD-26 | OPEN | TECH | Notifikasi in-app ke Admin saat diagnosis dikirim (§6.3.5). | §6.3.5 | Slice 3 | Indikator berbasis query (jumlah diagnosis `menunggu_review`) di menu Update Status; tanpa websocket. |
| OD-29 | FINAL (2 Des 2026) | TECH | Tabel `repairs` (selesai teknis oleh/kapan, berlaku per putaran Dalam Perbaikan) + `repair_logs` append-only (selesai, dikembalikan, kerusakan tambahan, siap diambil) + `part_usages`/`part_returns`. Teknisi klik Perbaikan Selesai → tetap di antrean "Menunggu cek Admin" → Admin Kembalikan (catatan wajib) atau Siap Diambil (penugasan berakhir). **Diubah CR-UJI-7 (10 Des 2026, OPEN-DECISIONS bagian G).** Perbaikan Selesai kini langsung Siap Diambil. Kerusakan tambahan → penawaran revisi (catatan wajib) → Menunggu Persetujuan; tolak → lanjut versi lama; setuju → versi lama Diganti. | §16.6, FR-TEK-DSH-03/08 | Slice 5, 8 | Diimplementasikan Slice 5B. |
| OD-32 | FINAL (2 Des 2026) — CR | KONFIRMASI | Cek status = **nomor nota + 4 digit terakhir nomor WA** pelanggan (change request atas FR-PUB-07, disetujui pemilik). Pesan gagal seragam; throttle 10/menit/IP (IP tidak disimpan); id pesanan di session, bukan URL; respons `no-store`. Data minimal: status & update yang dipublikasikan, merek/model, total penawaran terakhir, nama+alamat toko; tanpa nama lengkap, WA, foto, PIN/pola, nama teknisi. Cabang dari kode di nomor nota. | FR-PUB-07, §9.3 | Slice 4 | Diimplementasikan Slice 4. |
| OD-33 | FINAL (2 Des 2026) | KONFIRMASI | Tombol setuju/tolak dan simulasi localStorage di halaman cek status **dihapus**; keputusan pelanggan dicatat Admin (Slice 3B). | §16.5, §16.16 #4 | Slice 4 | Diimplementasikan Slice 4. |

## C. Konfigurasi & deployment

| ID | Status | Tipe | Pertanyaan | Sumber | Memblokir | Rekomendasi |
|---|---|---|---|---|---|---|
| OD-24 | DECIDED (3 Des 2026) | TECH | Ubah `.env` `SESSION_DRIVER=database` (SRS §2.2; tabel `sessions` sudah ada). Queue sudah `database`. | §2.2 | Tidak memblokir | Diterapkan di Slice 11A (`.env` lokal; `.env.example` sudah `database`). |
| OD-27 | FINAL sebagian | TECH | **FINAL (3 Des 2026, Slice 11B):** backup terenkripsi `BACKUP_KEY` (terpisah dari `APP_KEY`, disimpan di luar server), harian 02:00 WIB, retensi 30 harian + 12 bulanan, prosedur restore (BACKUP-RESTORE.md). **11 Des 2026:** salinan luar server = Cloudflare R2 (disk `offsite`, upload stream, retensi 30+12 di R2, server simpan 3 terakhir; gagal kirim → retensi lokal penuh + perintah gagal). Target hosting: shared hosting cPanel (tanpa worker; cron per menit cukup). Panduan: `docs/deployment/PANDUAN-DEPLOY.md`. **OPEN:** paket hosting final. | §16.14, §16.19 | Fase deployment | — |

## D. Keputusan FINAL

### OD-01 — Fondasi cabang sejak V1 (FINAL, 14 November 2026)

| Aspek | Keputusan |
|---|---|
| Tabel `branches` | Dibuat sejak V1; V1 hanya **satu cabang aktif**. |
| `branch_id` | Disiapkan pada tabel yang relevan (lihat tabel di bawah). |
| UI cabang | Tidak dibuat. |
| Role Owner | Dibuat di Slice 10 (OD-08). |
| Fitur multi-cabang | Tidak diimplementasikan (tanpa pemilihan/pindah cabang, tanpa laporan lintas cabang). |
| Akun | Admin dan Teknisi tetap masing-masing satu akun pada V1; jumlah akun tidak dibatasi sistem. |
| Lokasi kode | `app/Support` (komponen lintas modul yang disetujui Fase 0 #2); tidak menambah modul ke-15 (ARCH-01). Didaftarkan di `ModuleDependencyTest::TABLE_OWNERS` sebagai milik `Support` saat migration dibuat. |
| Konsistensi SRS v0.6 | Satu database & satu deployment (§16.2); perubahan rancangan 22 tabel dicatat dengan alasan (§16.18); kebutuhan baru sebagai change request ADR-001 (§16.19). |

**Tabel yang membutuhkan `branch_id`** (alasan lengkap: ADR-001 §7.1):

| `branch_id` | Tabel |
|---|---|
| Wajib | `orders`, `payments`, `stock_movements`, `purchases`*, `supplier_returns`*, `consultations`, `order_number_sequences` (`UNIQUE(branch_id, period)`, OD-03) |
| Nullable | `users` (Owner kelak tanpa cabang), `audit_logs` (aksi tanpa konteks cabang) |
| Mewarisi dari induk (tanpa kolom) | `order_photos`, `order_assignments`, `order_status_histories`, `order_priority_changes`*, `order_corrections`*, `order_device_accesses`*, `order_publications`, `device_handovers`, `diagnoses`, `diagnosis_versions`, `diagnosis_part_needs`, `quotes`, `quote_decisions`, item pembelian/retur*, garansi* |
| Global, tanpa `branch_id` | `customers` (OD-02), `service_categories` (OD-07 bagian FINAL; nama final, migration Fase 3.2.2) |
| Tergantung keputusan | `spare_parts` & saldo stok (OD-06), kategori sparepart & `device_models` (OD-07) |
| Tidak perlu | tabel bawaan Laravel |

\* Nama tabel belum final; tiga tabel `order_*` bertanda `*` berasal dari keputusan Fase 3.2 (PRIO-1, G12, G1).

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

Catatan keterkaitan: kode `NS01` dipakai sebagai penanda cabang di nomor nota (OD-03, di bawah).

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

**Kasus uji Migration C:** C1–C13 (PHASE-2-ROADMAP.md §3, slice 2.1; ruang nama kasus uji, bukan ID keputusan). **Pemeriksaan development sebelum dan
sesudah migration:** ADR-001 §7.2.

**Akses staf setelah fondasi:** akun Admin/Teknisi tanpa cabang valid ditolak oleh konteks staf
(ADR-001 §7.3 A); karena itu migration A–C dijalankan bersamaan dengan rilis kode fondasi.

### OD-02 — Profil pelanggan lintas cabang (FINAL)

| Aspek | Keputusan |
|---|---|
| Profil | Global lintas cabang; tabel `customers` tanpa `branch_id` (Fase 3.1, commit `dbfab56`). Satu orang satu profil utama (N1). |
| Nomor WA | Hanya nomor HP/seluler Indonesia (G3 FINAL: awalan `08`/`62`/`+62` diikuti `8`; telepon tetap, luar negeri, dan tanpa awalan ditolak; batas panjang = G3a OPEN; berlaku juga untuk formulir konsultasi publik FR-PUB-02). Kanonik `+62` di database, tampilan `08`; satu nomor boleh dipakai beberapa profil; tanpa unique; tanpa penggabungan otomatis (D9). Konfirmasi wajib bila nomor sudah dipakai profil lain, saat tambah (H3) maupun ubah nomor (H3a). |
| Riwayat & ringkasan | Dimiliki modul Orders; dihitung per `customer_id` dan **hanya dari cabang Admin yang login**; detail pesanan cabang lain tidak dapat dibuka (H1, H2, RP-1/RP-2). |

### OD-03 — Nomor nota (FINAL)

| Aspek | Keputusan |
|---|---|
| Format | `NS01-YYMM-0001` (kode cabang + periode + urut) — scope change atas contoh FR-ADM-ORD-04 `NS-YYMM-0001` (D1). |
| Keunikan | Unik per cabang; tidak boleh duplikat; nomor terpakai (termasuk pesanan batal) tidak dipakai ulang. |
| Reset | Setiap bulan. |
| > 9999 | Jumlah digit bertambah otomatis, mis. `NS01-2611-10000` (G13). |
| Data | `order_number_sequences` ber-`branch_id`, `UNIQUE(branch_id, period)`, `SELECT … FOR UPDATE` (§9.1). |
| Masih OPEN | Zona waktu penentuan periode `YYMM` (G2) — bukan bagian keputusan OD-03. |

### OD-22 — Isolasi Teknisi dengan akun bersama (FINAL, opsi a)

| Aspek | Keputusan |
|---|---|
| Isolasi | Per role dan per cabang; akun Teknisi hanya melihat pesanan dengan penugasan aktif di cabangnya; riwayat penugasan lama baca-saja (D5). Isi riwayat dan akses detail/foto/nilai setelah penugasan berakhir = **G1b OPEN** (bukan bagian keputusan OD-22). |
| Akun bersama | Tetap dipakai; pergantian Teknisi A → B tidak mengganti penugasan; progres baru = catatan baru, tidak menimpa/menghapus; sistem tidak mengklaim identitas teknisi individual (D8, G10). Nama teknisi individual: OD-21 DITUNDA. |
| Uji | AT-04 diuji sebagai: aksi Admin ditolak untuk Teknisi; pesanan tanpa penugasan aktif / cabang lain → 404. |

## E. Sudah diputuskan sebelumnya (jangan ditanyakan ulang)

Referensi singkat agar tidak dibuka kembali: **OD-01, OD-02, OD-03, OD-22, OD-34, OD-35 (bagian D)**; keputusan FINAL Fase 3.2 (PHASE-3.2-ORDERS-SPEC.md §1.1–§1.3); DEC-01..DEC-34; OPEN-01/03/07/08/09 CLOSED untuk
bisnis (§16.17); APPROVAL-01 (keputusan manual, tanpa token wajib); CONSULT-01; TECH-ACCOUNT-01;
ARCH-01; Laba Kotor rumus (§15, hanya **tanggal** yang terbuka di OD-11); keputusan V1 pemilik
(satu cabang **aktif**, satu Admin, satu Teknisi, tanpa Owner, tanpa UI multi-cabang, login staf tidak
ditampilkan publik, logout ke beranda; per 1 Des 2026 usaha punya 3 toko — NS02/NS03 disiapkan nonaktif, ADR-001 §8); Quote di modul Diagnosis; serah terima & kategori layanan
di Orders; Dashboard Admin di Reports; Dashboard/Antrean Teknisi di Repairs.

## F. Rekomendasi historis — HISTORICAL / SUPERSEDED

Bagian ini **bukan keputusan aktif**. Isinya rekomendasi developer yang pernah tercatat di dokumen
ini dan sudah digantikan keputusan pemilik. Disimpan hanya sebagai jejak.

| OD | Rekomendasi lama (HISTORICAL) | Status | Digantikan oleh |
|---|---|---|---|
| OD-02 | "Untuk V1 tidak berdampak; tetapkan sebelum migration `customers`." | SUPERSEDED | OD-02 FINAL (bagian D) |
| OD-03 | Opsi (a) `NS-YYMM-0001` satu urutan global, reset bulanan. | SUPERSEDED | OD-03 FINAL: `NS01-YYMM-0001` per cabang |
| OD-10 | Usulan Fase 0: konsultasi 1; penerimaan 1–5; diagnosis/proses/setelah 0–5; JPG/JPEG/PNG ≤ 5 MB; tanpa kompresi; tanpa penghapusan otomatis. | SUPERSEDED untuk foto penerimaan (D2, G14). Untuk bagian lain, rekomendasi aktif ada di bagian A. | OD-10 bagian A |
| OD-12 | Simpan nomor + nama penerima alternatif opsional. | SUPERSEDED untuk nomor (D4). Nama = G8 FINAL (1 Des 2026). | OD-12 bagian A |
| OD-14 | Cast `encrypted` (`APP_KEY`) + kolom metode/nilai di pesanan; pola sebagai urutan titik; audit "lihat" tanpa nilai; **penghapusan dalam transaksi serah terima**; larangan rotasi `APP_KEY` tanpa re-enkripsi. | SUPERSEDED. Pemicu penghapusan kini `selesai`/`dibatalkan` (G1). Aspek teknis dibahas ulang sebagai TS-1..3 (OPEN). | OD-14 bagian A; PHASE-3.2-ORDERS-SPEC.md §1.5 |
| OD-14 | D3/D15 (Fase 3.2 draft): PIN/pola tidak disimpan, hanya status ketersediaan akses (empat nilai `device_access_status`). | SUPERSEDED | G1 (16 Nov 2026) |
| OD-22 | Rekomendasi opsi (a). | Menjadi keputusan (bukan lagi rekomendasi) | OD-22 FINAL (bagian D) |
| OD-21 | Tabel kecil nama teknisi + kolom opsional pada penugasan/diagnosis/pemakaian. | SUPERSEDED (ditunda) | OD-21 DITUNDA (D8) |
| OD-07 / OD-15 | Kategori layanan: belum ada rekomendasi / boleh mulai kosong. | Menjadi keputusan untuk kategori layanan | D6 |

---

## G. Perubahan alur hasil uji coba di toko — CR-UJI (FINAL, 10 Desember 2026)

Change request (SRS §16.19) dari uji coba manual pemilik bersama pemakai di toko. Alasan utama:
saat toko ramai, langkah yang terlalu banyak klik membuat Admin/Teknisi lambat; akun staf dipakai
bersama (1 Admin + 1 Teknisi per toko, OD-08), sehingga memilih teknisi dan mengubah status
manual tidak menambah informasi. Semua jejak (riwayat status, riwayat koreksi, audit log) tetap ada.

| ID | Perubahan (FINAL) | Mengganti / mengubah | Implementasi |
|---|---|---|---|
| CR-UJI-1 | **Kebutuhan awal dihapus** dari form penerimaan dan form koreksi; cukup **Keluhan**. Kolom `orders.initial_need` dibuat nullable dan dipertahankan agar pesanan lama tetap menampilkan isinya. Riwayat servis pelanggan menampilkan keluhan. | D12, AC-21, G12a (field kebutuhan awal), FR-ADM-ORD-09 | `StoreOrderRequest`, `CorrectOrderRequest`, migration `2026_12_10_950001` |
| CR-UJI-2 | **Mode layanan wajib** (Ditunggu / Ditinggal) saat penerimaan dan koreksi. Admin dapat **mengganti cepat** Ditunggu ↔ Ditinggal di detail pesanan (pesanan belum Selesai/Dibatalkan) tanpa mengisi alasan; tercatat di riwayat koreksi dengan alasan otomatis "Pelanggan mengganti mode layanan." Pesanan Ditunggu diberi lencana **Ditunggu** di daftar, dashboard, dan antrean teknisi. | N4 (opsional), AC-33 (nilai kosong) | `OrderCorrectionController::switchMode`, route `admin.pesanan.mode` |
| CR-UJI-3 | **Foto penerimaan opsional (0–5).** Boleh dilewati saat toko ramai; foto yang ditambah belakangan berlabel **Foto tambahan** (bukan foto awal). Format dan ukuran tetap (JPG/PNG ≤ 5 MB, maks 5). Pemilik: dianjurkan tetap memfoto bila tidak ramai. | OD-10 ("wajib 1–5"), D2 | `StoreOrderRequest` (`photos` nullable) |
| CR-UJI-4 | **Penugasan otomatis.** Bila cabang tepat punya **satu** akun Teknisi aktif, pesanan langsung ditugaskan ke akun itu saat dibuat (catatan "Ditugaskan otomatis"). Lebih dari satu akun → Admin memilih seperti sebelumnya. Pesanan lama tanpa teknisi ditugaskan otomatis saat Mulai Diagnosis. | D14 ("penugasan boleh menyusul"), langkah 7 alur §3 | `AssignmentService::assignBranchTechnician` |
| CR-UJI-5 | **Dalam Pemeriksaan otomatis.** Tombol manual "Ubah ke Dalam Pemeriksaan" dihapus. Status berubah saat Teknisi (atau Admin) menekan **Mulai Diagnosis**; riwayat status mencatat siapa yang menekan. Syarat penugasan aktif (AC-10) tetap. Ubah status manual Admin tinggal **Batalkan Pesanan**. | D11 (Admin mengubah eksplisit; Teknisi tidak mengubah status), OD-23 ("status pesanan tidak diubah diagnosis") | `StatusTransitionService::transitionByDiagnosis`, `DiagnosisWorkflow::start` |
| CR-UJI-6 | **Keputusan langsung pelanggan Ditunggu.** Untuk pesanan Ditunggu, setelah diagnosis diisi, Teknisi/Admin menyampaikan biaya secara lisan lalu menekan **Pelanggan setuju, kerjakan** (→ Dalam Perbaikan) atau **Pelanggan menolak** + alasan (→ Dibatalkan). Tanpa review Admin dan tanpa langkah kirim penawaran terpisah: dalam satu transaksi diagnosis dikirim + disetujui, penawaran dibuat dari estimasi teknisi dengan catatan "Disampaikan langsung ke pelanggan di toko.", keputusan dicatat, dan audit `diagnosis.walk_in_decided`. Harga untuk pesanan Ditunggu ditentukan Teknisi; "Kirim ke Admin" tetap tersedia bila ragu. Pesanan Ditinggal tetap lewat review Admin + penawaran. | OD-23 (review Admin wajib), §16.5 untuk pesanan Ditunggu | `WalkInDecision`, route `*.diagnosis.langsung` |
| CR-UJI-7 | **Siap Diambil otomatis.** Saat Teknisi (atau Admin) menekan **Perbaikan Selesai**, pesanan langsung **Siap Diambil** dan penugasan berakhir; tidak ada lagi tahap "Menunggu cek Admin". Tombol lama (Siap Diambil / Kembalikan ke teknisi) hanya untuk pesanan yang sudah terlanjur di tahap itu. | OD-29 (cek Admin sebelum Siap Diambil) | `RepairWorkflow::complete` |
| CR-UJI-8 | **Isian PIN/pola toleran format** (teknis, bukan perubahan kebijakan G1): PIN boleh berspasi/strip lalu dirapikan; pola boleh diketik `1596`, `1 5 9 6`, atau `1-5-9-6` lalu disimpan `1-5-9-6`; password tidak diubah. Petunjuk sesuai metode + tombol lihat isian; pemberitahuan bahwa isian dikosongkan setiap ada error (AC-52 tetap). | TS-1 (representasi pola tetap) | `StoreOrderRequest::normalizeSecret` |
| CR-UJI-9 | **Harga sparepart di katalog** (ganti lihat Excel): tiap sparepart punya Modal (GROSIR), Harga pasang ke pelanggan (USER, termasuk jasa pasang) + Harga pasang terendah saat nego ("280/250"), dan Harga toko (jual lepas). Harga sama di 3 toko; Harga toko hanya tampil untuk Owner dan toko yang jual sparepart lepas (`branches.sells_parts`, sekarang hanya NS01 ITC). **Semua peran boleh lihat semua harga, termasuk Teknisi dan modal** (keputusan Owner; menggantikan sifat "modal rahasia Admin" di DEC-28/AT-31). Ubah harga oleh Admin/Owner lewat form atau import Excel (kolom Harga pasang / Harga pasang terendah / Harga toko); setiap perubahan dicatat (`spare_part_price_changes`). Katalog punya tab kategori + merek HP, filter "Belum ada harga", dan ubah harga langsung di baris (✎, kembali ke daftar yang sama). Saat diagnosis, kotak cari per baris sparepart (semua kata cocok ke nama/tipe HP), sparepart yang cocok dengan HP pesanan tampil paling atas, dan estimasi biaya terisi otomatis dari jumlah Harga pasang sparepart terpilih (tetap bisa diubah). `stock_balances.last_cost` tetap = modal pembelian terakhir per cabang. | DEC-28, AT-31 | `PriceUpdate`, `SparePartList::categoryTabs/brandTabs`, `Workspace::showsShopPrice`, `diagnosis/_form` |
| CR-UJI-10 | **Form Stok Masuk untuk belanja rutin & mendadak**: tab Kategori + Merek HP dan kotak cari (semua kata cocok dari awal kata di nama/SKU/tipe HP, plus sebutan sehari-hari: iphone→ip, batre→batt, samsung→sm; panah + Enter) dengan daftar hasil di halaman, klik = tambah baris, pilih barang sama lagi = jumlah +1; jumlah pakai tombol − / + atau diketik; harga beli terisi dari beli terakhir di cabang ini (kalau belum ada: modal katalog), tetap bisa diubah; subtotal + total langsung. "Untuk nota pesanan" dipindah ke bagian opsional yang bisa dibuka (terbuka otomatis bila datang dari pesanan). Link dari detail sparepart memilih barangnya langsung (`?sparepart=`). Data & validasi server tidak berubah. | §14.4.3 | `admin/pembelian/create`, `PurchaseController::create` |
| CR-UJI-11 | **Stok Masuk memperbarui Modal katalog otomatis** (keputusan Owner: harga beli baru = ada kenaikan/turun harga dari supplier). Berlaku semua toko; tercatat di riwayat harga dengan sumber "stok masuk". Pengecualian: nota bertanggal mundur tidak menimpa modal yang diubah setelah tanggal nota itu. Modal pembelian terakhir per cabang (`stock_balances.last_cost`) tetap dicatat seperti biasa. | CR-UJI-9 | `PurchaseService::record`, `PriceUpdate::SOURCE_PURCHASE` |
| CR-UJI-12 | **Kualitas terpisah + kualitas baru dari Stok Masuk**: di Pilih Barang dan Barang Masuk, nama barang dan kualitas tampil di kolom sendiri. Kualitas yang belum ada (sering untuk LCD) dibuat langsung dari barang yang sama lewat "+ Kualitas lain": isi nama kualitas (+ modal opsional) → sparepart baru dibuat dengan kategori, nama barang, stok min, dan tipe HP disalin, lalu langsung masuk daftar Barang Masuk. Nama + kualitas tetap unik (dobel ditolak). | CR-UJI-10 | `SparePartController::storeVariant`, `StoreVariantRequest`, route `sparepart.kualitas` |
| CR-UJI-13 | **Retur Supplier banyak barang sekaligus**: satu kiriman bisa banyak baris (Tambah barang), tiap baris punya supplier, sparepart, asal stok (rusak/tersedia), jumlah (− / +), dan alasan sendiri — jadi 2 barang dari supplier yang sama atau dari 2 supplier berbeda dicatat sekali. Baris baru mengikuti supplier baris sebelumnya. Tetap 1 catatan retur per barang (jawaban supplier diproses per barang seperti biasa). Satu transaksi: satu baris gagal → tidak ada yang tersimpan. Daftar sparepart hanya yang punya stok di cabang ini. | §16.9, Slice 7A | `SupplierReturnService::sendMany`, `SupplierReturnController::storeMany` |
| CR-UJI-14 | **Garansi default kategori tersimpan langsung** saat pilihan diubah (tanpa reload / klik Simpan; tombol Simpan muncul lagi bila gagal). | OD-18, Slice 7B | `CatalogMasterController::categoryWarranty` (JSON), `admin/sparepart/master` |
| CR-UJI-15 | **Daftar pesanan admin: filter tanggal + urutan kerja.** Filter tanggal diterima: Semua (bawaan, agar pesanan lama yang belum selesai tetap terlihat) / Hari Ini / Kemarin / 7 Hari / 30 Hari / rentang tanggal; hitungan chip status ikut periode. Urutan bawaan **Urutan kerja**: masih dikerjakan → Siap Diambil → Selesai/Batal; lalu Prioritas Tinggi → pelanggan ditunggu → paling lama masuk (nomor antrean #). Tiap baris menampilkan umur pesanan (merah ≥ 3 hari) dan **langkah berikutnya** per status. Pilihan lain: Terbaru masuk. | FR-ADM-ORD (daftar), AC-15 | `OrderController::index/workOrder`, `OrderDateFilter`, `ServiceStatus::nextStep` |
| CR-UJI-16 | **Owner — Stok Sparepart lebih jelas.** Kartu Habis / Menipis / Segera habis bisa diklik → tabel stok per toko langsung tersaring (kartu Perkiraan belanja → daftar belanja). Kolom tabel diberi kode + nama toko ("NS01 Toko ITC"); chip filter dengan jumlah; tabel dipecah per 50 baris. **Habis = pernah distok di toko itu lalu jadi 0** (atau punya stok minimum / terpakai 30 hari); barang yang belum pernah distok = "Belum distok" (bukan Habis), agar ribuan barang katalog dari daftar harga tidak membanjiri hitungan Habis. Catatan panjang di bawah tabel diganti keterangan singkat di atas tabel; kolom "Stok min". | Slice 12A | `OwnerStock::cell`, `OwnerStockController::index`, `owner/stok` |
| CR-UJI-17 | **Area Teknisi disamakan dengan Admin/Owner.** Tema gelap/terang + tombol ganti tema; pesan sukses tampil (sebelumnya hilang); badge jumlah antrean di menu; judul besar diganti baris ringkas; kartu dashboard bisa diklik ke antrean per tahap; strip status diagnosis (revisi disorot). **Antrean** tetap tabel baris (mudah dipindai, sama dengan Admin; jadi kartu di layar sempit), seluruh baris bisa diklik, nomor urut kerja, pill status/prioritas, label Ditunggu (sebelumnya tidak pernah muncul karena kolom tidak diambil), umur pesanan, **langkah berikutnya** per status, tab tahap (Perlu diagnosis / Perbaikan / Tunggu persetujuan). Urutan: yang bisa dikerjakan dulu → Tinggi → ditunggu → terlama; Menunggu Persetujuan di bawah. Detail pesanan: header seperti Admin, panel Perbaikan di atas saat Dalam Perbaikan. Form pemakaian sparepart (Teknisi & Admin): hanya barang berstok + kebutuhan diagnosis, kotak cari, jumlah − / +. | AC-15, FR-TEK-ANT, FR-TEK-DSH | `teknisi/*`, `TechnicianWorkload::queue`, `ServiceStatus::technicianStep`, `RepairBoard::partOptions`, `repairs/_usage-form` |
| CR-UJI-18 | **Filter tanggal di semua halaman Teknisi** (Semua / Hari Ini / Kemarin / 7 Hari / 30 Hari / pilih rentang tanggal; bar sama dengan daftar pesanan Admin). Antrean & Diagnosis: tanggal diterima (bawaan semua, agar pesanan lama yang belum selesai tetap terlihat). Riwayat: tanggal penugasan berakhir. Dashboard: bawaan 7 hari, hanya kartu Selesai + grafik diagnosis dikirim yang ikut tanggal (kartu antrean = keadaan sekarang); rentang > 31 hari dikelompokkan per minggu. | FR-TEK-DSH-03/07, FR-TEK-ANT | `OrderDateFilter`, `partials/date-filter-bar`, `RepairBoard::finishedBetween`, `TechnicianDashboardStats::diagnosesPerDay` |
| CR-UJI-19 | **Detail pesanan Teknisi untuk orang awam.** Panel Perbaikan jadi langkah bernomor: ① Sparepart yang dipakai (daftar sederhana + satu kotak ketik-lalu-klik, jumlah − / +, tombol "Simpan sparepart") → ② "Sudah selesai diperbaiki?" (catatan boleh kosong + tombol besar "Selesai — HP siap diambil"); "Ketemu kerusakan lain? Lapor ke Admin" dilipat (jarang dipakai); riwayat perbaikan dilipat. Data dikelompokkan: HP & keluhan (keluhan disorot, PIN/pola) lalu Pelanggan ("Menunggu di toko?"); riwayat penugasan dilipat. Kotak sparepart yang sama dipakai di panel Admin. | §14.4.4, AT-28/29 | `repairs/technician-panel`, `repairs/_usage-form`, `teknisi/pesanan/show` |
| CR-UJI-20 | **Antrean Teknisi: tab "Siap diambil"** — HP yang sudah selesai dikerjakan akun ini (penugasan berakhir karena perbaikan selesai) dan masih Siap Diambil, menunggu pelanggan. Terpisah dari antrean kerja (tanpa nomor urut), ikut filter tanggal. | AC-15 | `TechnicianWorkload::readyForPickup`, `teknisi/antrean` |
| CR-UJI-21 | **Form diagnosis: kotak sparepart ketik-lalu-klik + pelanggan ditunggu di paling atas.** Dropdown bawaan browser (2.000+ baris, tampil polos) diganti kotak cari bergaya sama dengan Perbaikan: cocok untuk HP pesanan (★) lalu yang ada stok di atas, maks 10 hasil, panah/Enter/Escape; harga katalog tetap otomatis ke estimasi. Panel "Pelanggan menunggu di toko" dipindah ke atas isian dengan 3 langkah (isi temuan & biaya → sampaikan biaya yang tampil langsung → klik jawaban pelanggan). | AC-15, CR-UJI-9 | `diagnosis/_form` |
| CR-UJI-22 | **Area Teknisi di HP.** Petunjuk antrean & "Langkah berikutnya" jadi paragraf mengalir; kartu antrean tidak menulis prioritas Normal; panel Perbaikan: nomor langkah di samping judul, kotak cari sparepart selebar layar, tombol penuh; kebutuhan sparepart diagnosis jadi kartu bertumpuk (katalog / manual / jumlah); kartu riwayat penugasan terlipat rapat. | — | `admin-theme.css`, `teknisi/partials/queue-table` |
| CR-UJI-23 | **Panel Perbaikan Admin dibuat seperti Teknisi.** Bila teknisi sudah tandai selesai, kotak hijau "Teknisi bilang sudah selesai — cek HP" paling atas dengan tombol besar "Sudah oke — Siap Diambil" dan lipatan "Belum beres? Kembalikan ke teknisi". Tabel pemakaian 7 kolom diganti daftar (nama, waktu · pencatat, jumlah, harga modal, total modal) dengan tombol "Kembalikan" per barang yang membuka form kecil (jumlah, ke stok / stok rusak, alasan). "Dikerjakan tanpa akun teknisi? Tandai selesai" dan riwayat perbaikan dilipat. | AT-28/29 | `repairs/admin-panel` |
| CR-UJI-24 | **Dashboard Teknisi: kartu "Siap diambil"** — jumlah HP yang selesai dikerjakan akun ini dan masih menunggu pelanggan (keadaan sekarang, tidak ikut filter tanggal); keterangan "terlama N hari di toko" merah bila ≥ 3 hari; klik → tab Siap diambil di Antrean. | AC-15 | `TechnicianDashboardController`, `teknisi/dashboard` |
| CR-UJI-25 | **Halaman hasil Cek Status pelanggan dirapikan.** Satu kolom: kartu ringkasan (nomor nota, HP, lencana status berwarna, kalimat sederhana per status, pesan dari toko, waktu update) + 6 tahapan (Diterima → Dicek → Setuju biaya → Diperbaiki → Siap diambil → Selesai) dari status yang **dipublikasikan** saja (FR-PUB-08); kartu Estimasi biaya, Pembayaran (sisa dibayar saat ambil), Lokasi + tautan Google Maps; riwayat update vertikal; tombol Cek nota lain. Rapi di HP. | FR-PUB-08, Slice 4/6 | `customer/status-hasil`, `payments/public-summary`, `customer-status-hasil.css` |
| CR-UJI-26 | **Cek Status tanpa muat ulang + nama pelanggan.** Form dikirim lewat fetch: salah nota/4 digit WA → pesan langsung di bawah form (kolom WA dikosongkan & difokuskan), tidak lompat ke atas halaman; terlalu banyak percobaan → pesan tunggu 1 menit. Tanpa JavaScript tetap kembali ke `#cek-status`. **Keputusan pemilik (11 Des 2026):** halaman hasil menampilkan **nama pelanggan** (hanya setelah nota + 4 digit WA cocok); nomor HP, PIN, foto, nama teknisi tetap tidak ditampilkan — menggantikan aturan "tanpa nama" di Slice 4. | FR-PUB-07/08, Slice 4 | `PublicTrackingController`, `PublicTracking`, `customer/sections/status`, `customer/status-hasil` |
| CR-UJI-27 | **Form Cek Status di beranda dirapikan.** Nomor nota & 4 angka terakhir WA sejajar (bertumpuk di HP) dengan label dan petunjuk yang terbaca (13–16px), kolom WA berawalan "08•• ••••" dan hanya menerima angka, tombol Cek Status penuh, pesan salah dalam kotak merah, bantuan "Lupa nomor nota?". | Slice 4 | `customer/sections/status`, `customer-status.css` |
| CR-UJI-28 | **Siap deploy shared hosting.** Foto dikecilkan otomatis di browser sebelum diunggah (sisi terpanjang 1600px JPEG ±200–400 KB; foto kecil dibiarkan; gagal → file asli, batas 5 MB server tetap) untuk semua input foto. Backup dikirim ke Cloudflare R2 (OD-27). Laravel 12.75 → 12.77 (6 advisory keamanan). | OD-27 | `resources/js/photo-shrink.js`, `OffsiteBackup`, `BackupCommand`, `config/backup.php` |
| CR-UJI-29 | **Data master laptop → server baru.** `nayla:master-export` (cabang, kategori layanan & sparepart, model HP, sparepart + harga, pasangan model HP; tanpa akun/pelanggan/pesanan/stok/supplier, `prices_updated_by` dikosongkan) dan `nayla:master-import` (hanya database belum dipakai; kategori bawaan diganti; ID dipertahankan; cabang baru nonaktif; file dicek sha256). Production mulai bersih tanpa data demo. | OD-27 | `app/Support/MasterData`, PANDUAN-DEPLOY §8 |
| CR-UJI-30 | **"Ingat saya di perangkat ini" 30 hari untuk akun toko.** Admin & teknisi bisa tetap masuk di PC/HP toko (cookie remember 30 hari, `auth.guards.web.remember`); Owner tidak pernah diingat (password + 2FA). Logout hanya perangkat itu (`logoutCurrentDevice`) supaya perangkat toko lain tidak ikut keluar. Reset password / nonaktif oleh Owner membatalkan semua perangkat. Syarat: perangkat toko dikunci. | §16.3 | `LoginController`, `config/auth.php`, `auth/login` |
| CR-UJI-31 | **Update harga dari Excel daftar harga supplier (format asli).** Menu Sparepart → Harga Supplier (Admin & Owner): unggah "NAYLA SPAREPART <tanggal>.xlsx" → pratinjau (naik / turun / belum ada di katalog / tidak ada lagi di Excel) → simpan. Kolom dicari dari judul (GROSIR = modal, TOKO ITC/NITC = toko, USER/PASANG = pasang, "280/250" = normal/terendah; BATRE 100A HARGA 1/2; FLEXIBLE BOARD & UI CHARGE hanya toko); semua 22 sheet dibaca; kolom berangka tanpa judul jelas (HARGA, kolom kosong, angka "@" di nama, IPAD) tampil sebagai peringatan "angka belum jelas" dan artinya dipilih di pratinjau (modal / toko / pasang / abaikan, bawaan abaikan; contoh angka tampil bersama nama barangnya). Semua barang di kolom yang belum jelas tampil per sheet dengan angka asli Excel + kotak Modal/Toko/Pasang/Terendah yang bisa dikoreksi; isian ikut tersimpan saat Simpan dan tidak hilang saat Terapkan. Harga toko di pratinjau hanya tampil untuk cabang yang jual sparepart (ITC) dan Owner. Pratinjau diberi petunjuk 5 langkah. Barang dobel di sheet yang sama: baris atas dipakai (dicek vs 30 Nov: papa mengubah blok atas); yang harganya beda tampil sebagai peringatan. Baris ↔ barang lewat `spare_parts.price_list_key` = sha1("SHEET|nama · kualitas" dari Excel), diisi sekali dari Excel 30 Nov (2.144 barang) dan ikut export data master. Baris baru: saran "sama dengan" hanya dari barang yang hilang dari file, kualitas harus sama (nama sama / tipe HP ditambah); kualitas beda = barang lain (Owner, 12 Des); selain itu tambah barang baru atau lewati. USER satu angka tidak menghapus harga terendah lama (kecuali lebih tinggi dari harga pasang baru). Stok tidak disentuh; riwayat harga sumber `import`. Perubahan sedikit tetap manual dari katalog. | §14.4 | `Inventory/PriceList/*`, `SupplierPriceListController`, `sparepart/harga-supplier*` |

Alur status setelah CR-UJI:

| Status | Berubah saat |
|---|---|
| Baru Dicatat | Admin menyimpan pesanan (teknisi cabang langsung ditugaskan) |
| Dalam Pemeriksaan | Mulai Diagnosis |
| Menunggu Persetujuan | Penawaran dikirim (pesanan Ditinggal) |
| Dalam Perbaikan | Pelanggan setuju (dicatat Admin, atau langsung di toko untuk Ditunggu) |
| Siap Diambil | Perbaikan Selesai |
| Selesai | Serah terima dicatat dan pembayaran lunas |
| Dibatalkan | Admin membatalkan (alasan wajib), atau pelanggan menolak penawaran |

Perubahan tampilan terkait (bukan perubahan aturan): kartu status dashboard Admin diringkas menjadi
alur Pesanan Masuk → Diproses (diperiksa/diperbaiki) → Siap Diambil → Selesai; isian perangkat di form
penerimaan memakai pencarian dari master model HP (Merek/Model tetap bisa diketik manual).

