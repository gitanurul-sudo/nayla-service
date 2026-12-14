# Panduan Deploy — Nayla Service (shared hosting cPanel)

Untuk pemula. Ikuti urutan. Contoh memakai domain `naylaservice.id` dan user cPanel `nayla`;
ganti dengan punya kamu.

## 0. Syarat paket hosting

| Wajib | Cek di mana |
|---|---|
| PHP **8.4 atau lebih baru** (8.5 lebih bagus) | cPanel → *Select PHP Version* / *MultiPHP Manager* |
| Ekstensi PHP: `pdo_mysql`, `mbstring`, `openssl`, `zip`, `fileinfo`, `gd`, `intl`, `bcmath`, `curl` | *Select PHP Version* → Extensions |
| **SSH** (terminal) | cPanel → *Terminal* atau *SSH Access* |
| **Cron Jobs** | cPanel → *Cron Jobs* |
| Folder web bisa diarahkan ke `public` | cPanel → *Domains* → Document Root |
| MySQL / MariaDB | cPanel → *MySQL Databases* |
| SSL gratis (Let's Encrypt / AutoSSL) | cPanel → *SSL/TLS Status* |

Tidak perlu: root, queue worker, Redis, WebSocket. Aplikasi ini tidak memakainya.

## 1. Simpan 3 kunci rahasia (PENTING)

Ketiganya wajib disimpan di **password manager** (Bitwarden, Google Password Manager, dll.) atau
catatan aman di HP owner. **Jangan hanya di server.** Kalau server rusak dan kunci hilang, data tidak
bisa dibuka lagi.

| Kunci | Fungsi | Dibuat dengan |
|---|---|---|
| `APP_KEY` | Enkripsi sesi & data aplikasi | `php artisan key:generate --show` |
| `DEVICE_SECRET_KEY` | Enkripsi PIN/pola HP pelanggan | `php artisan nayla:device-key` |
| `BACKUP_KEY` | Membuka file backup | `php artisan nayla:backup-key` |

Dibuat **sekali** saat deploy pertama (langkah 5). Jangan dibuat ulang setelah aplikasi dipakai:
data lama tidak akan terbaca.

## 2. Siapkan Cloudflare R2 (tempat backup di luar server)

1. Daftar di dash.cloudflare.com (gratis) → menu **R2 Object Storage** → aktifkan (perlu kartu, tapi
   gratis sampai 10 GB).
2. **Create bucket** → nama mis. `nayla-backup`, lokasi *Asia-Pacific*.
3. **Manage R2 API Tokens** → *Create API token* → izin **Object Read & Write**, hanya untuk bucket
   `nayla-backup`.
4. Catat: *Access Key ID*, *Secret Access Key*, dan *endpoint*
   (`https://<account-id>.r2.cloudflarestorage.com`). Secret hanya tampil sekali.

Backup sudah terenkripsi `BACKUP_KEY` sebelum dikirim, jadi Cloudflare tidak bisa membaca isinya.

## 3. Siapkan database

cPanel → *MySQL Databases*:
1. Buat database, mis. `nayla_app` (cPanel menambah awalan, jadi `nayla_nayla_app`).
2. Buat user database + password kuat.
3. *Add user to database* → centang **ALL PRIVILEGES**.

## 4. Upload aplikasi

Struktur folder di server:

```
/home/nayla/
├── nayla-service/        ← seluruh aplikasi (BUKAN di public_html)
│   ├── app/ config/ vendor/ ...
│   └── public/           ← satu-satunya folder yang boleh dibuka dari internet
└── public_html/
```

**Di laptop** (folder proyek):

```bash
npm run build
composer install --no-dev --optimize-autoloader
```

Lalu zip proyek **tanpa** `node_modules`, `.env`, `.git`, `storage/app/backups`, `storage/logs/*.log`.
Upload zip lewat cPanel *File Manager* ke `/home/nayla/`, ekstrak jadi folder `nayla-service`.

Setelah upload, di laptop jalankan lagi `composer install` (supaya paket tes kembali untuk development).

**Arahkan domain ke folder public:** cPanel → *Domains* → domain kamu → *Document Root* =
`nayla-service/public`. (Kalau hosting tidak mengizinkan, minta CS "ubah document root ke
nayla-service/public".)

## 5. Isi `.env` di server

Di *Terminal* cPanel:

```bash
cd ~/nayla-service
cp .env.example .env
php artisan key:generate
php artisan nayla:device-key      # salin barisnya ke .env
php artisan nayla:backup-key      # salin barisnya ke .env
```

Edit `.env` (File Manager → Edit). Nilai produksi:

```
APP_ENV=production
APP_DEBUG=false
APP_URL=https://naylaservice.id
LOG_LEVEL=warning

DB_HOST=localhost
DB_DATABASE=nayla_nayla_app
DB_USERNAME=nayla_appuser
DB_PASSWORD=<password database>

SESSION_SECURE_COOKIE=true

BACKUP_OFFSITE_DISK=offsite
R2_ACCESS_KEY_ID=<dari langkah 2>
R2_SECRET_ACCESS_KEY=<dari langkah 2>
R2_BUCKET=nayla-backup
R2_ENDPOINT=https://<account-id>.r2.cloudflarestorage.com
```

**Sekarang simpan `APP_KEY`, `DEVICE_SECRET_KEY`, `BACKUP_KEY` ke password manager** (langkah 1).

## 6. Siapkan database & cache

```bash
php artisan migrate --force
php artisan storage:link
php artisan config:cache
php artisan route:cache
php artisan view:cache
php artisan event:cache
```

Setiap kali `.env` diubah: jalankan `php artisan config:cache` lagi.

## 7. Pasang cron (satu baris)

cPanel → *Cron Jobs*. Nimbus Go hanya boleh **tiap 6 menit**, jadi isi: menit `*/6`, jam/hari/bulan/hari-minggu `*`.

```
*/6 * * * * cd /home/nayla/nayla-service && /opt/alt/php85/usr/bin/php artisan schedule:run >> /dev/null 2>&1
```

- Path PHP harus versi 8.4+ (cek di Terminal: `ls /opt/alt/` atau tanya CS "path PHP 8.5 untuk cron").
- Semua jadwal aplikasi sengaja di menit kelipatan 6 (00, 30), jadi tidak ada yang terlewat.
  Kalau nanti pindah ke paket yang boleh per menit, cukup ganti `*/6` jadi `*`.

Tugas otomatis harian (WIB): 02:00 backup + kirim ke R2, 03:00 & 03:30 bersih foto yatim, 23:00 tandai kas
belum ditutup.

## 8. Data master & akun

### 8a. Bawa data master dari laptop

Data master = cabang, kategori layanan, kategori sparepart, model HP, sparepart + harga, pasangan
sparepart–model HP. **Tidak ikut:** akun, pelanggan, pesanan, konsultasi, stok, supplier.

**Di laptop:**

```bash
php artisan nayla:master-export
```

File muncul di `storage/app/master-data-<tanggal>.json`. Upload ke server, mis. `~/nayla-service/storage/app/`.

**Di server (production, setelah `migrate`):**

```bash
php artisan nayla:master-import storage/app/master-data-<tanggal>.json
```

- Hanya jalan di database **baru** (belum ada pesanan, pelanggan, sparepart, stok). Kalau sudah
  dipakai, ditolak tanpa mengubah apa pun.
- Kategori bawaan diganti isi file. NS01 tidak diubah; NS02 & NS03 masuk **nonaktif**.
- File yang diedit/rusak ditolak (sha256).
- Setelah selesai, hapus file `.json` dari server.
- Ikut terbawa: kunci penghubung tiap sparepart ke baris Excel supplier, jadi menu
  **Sparepart → Harga Supplier** langsung bisa dipakai di server.

**Update harga berikutnya (Excel baru dari supplier):** Owner/Admin buka Sparepart → Harga Supplier,
unggah Excel apa adanya, cek pratinjau (naik / turun / barang baru), lalu Simpan. Perubahan satu-dua
barang cukup diubah langsung dari baris katalog.

### 8b. Akun owner (sekali, lewat Terminal)

```bash
php artisan nayla:staff-create --role=owner --name="Nama Owner" --email=emailowner@gmail.com
```

Password diketik dua kali, tidak tampil di layar. Lalu owner login → menu **Keamanan** → aktifkan
**2FA** (Google Authenticator di HP owner) → simpan kode cadangan di password manager.

### 8c. Akun toko & stok (lewat web, oleh owner)

1. Menu **Akun Toko** → buat Admin NS01 dan Teknisi NS01 (email mis. `itc@naylaservice.com`,
   bisa dibuat gratis di cPanel → *Email Accounts*).
2. Isi stok asli NS01 lewat **Stok Masuk** (stok tidak ikut dari laptop).
3. NS02 & NS03 nanti: buat akun admin cabang dulu, isi stok, baru **Aktifkan** di menu Cabang.

### 8d. Perangkat toko

- Saat login di PC/HP toko, centang **"Ingat saya di perangkat ini (30 hari)"**: tidak perlu login
  ulang tiap hari. Owner tidak bisa diingat (selalu password + 2FA).
- **Wajib:** PC kasir pakai password Windows + kunci layar otomatis 5 menit; HP toko pakai PIN/pola.
  Simpan password di browser boleh asal perangkat terkunci.
- Pasang ikon di layar HP: buka `/login` di Chrome → ⋮ → *Tambahkan ke layar utama*.
- **Perangkat hilang/dicuri:** owner login dari HP sendiri → *Akun Toko* → **Reset password** akun
  admin & teknisi cabang itu. Semua perangkat (termasuk yang "diingat") langsung keluar.

Data demo (pesanan dummy, konsultasi, akun laptop) hanya untuk **staging** — jangan ke production.

## 9. Cek setelah deploy

- [ ] `https://` terbuka dengan gembok (SSL aktif). Nyalakan cPanel → *Domains* → **Force HTTPS Redirect**
      supaya `http://` pindah ke `https://`.
- [ ] Halaman salah alamat menampilkan "404", **bukan** pesan error panjang (berarti `APP_DEBUG=false`).
- [ ] Login owner, admin, teknisi berhasil; 2FA owner diaktifkan.
- [ ] Buat 1 pesanan uji + foto dari HP → foto masuk, ukuran kecil.
- [ ] Cek status pesanan dari HP lain (nomor nota + 4 angka WA).
- [ ] `php artisan nayla:backup` → muncul "Salinan luar server: nayla-backups/..." dan file terlihat di
      dashboard R2.
- [ ] Besok pagi: cek R2 ada backup baru jam 02:00 (berarti cron jalan).
- [ ] Hapus pesanan uji (atau batalkan) sebelum toko mulai pakai.

## 10. Uji coba & rutin

- **Uji coba 1 hari** di NS01 ITC dengan pesanan asli sebelum cabang lain diaktifkan.
- **Tiap minggu:** lihat `storage/logs/laravel.log` ada `backup.failed` / `backup.offsite_failed`?
- **Tiap bulan:** uji restore (lihat `BACKUP-RESTORE.md`).

## 11. Staging (tempat uji + web demo dosen)

Dua tempat terpisah di hosting yang sama:

| | Production | Staging |
|---|---|---|
| Alamat | `naylaservice.id` | `staging.naylaservice.id` |
| Folder | `~/nayla-service` | `~/nayla-staging` |
| Database | `nayla_nayla_app` | `nayla_nayla_staging` (terpisah) |
| Data | Asli toko | Dummy, boleh dirusak |
| Backup R2 | Aktif | **Mati** (`BACKUP_OFFSITE_DISK` kosong) |
| Cron | Ada | Tidak perlu |

Alur update: **laptop → staging (coba, cek di HP) → production.**

Aturan:
- Data staging **tidak pernah** dipindah ke production, dan sebaliknya.
- Kunci staging **beda** dari production.
- Kunci staging dengan password: cPanel → *Directory Privacy* → folder `nayla-staging/public` → aktifkan,
  buat user + password (beri ke dosen saat demo). Google dan pelanggan tidak bisa masuk.

### Pasang staging

1. cPanel → *Domains* → buat subdomain `staging.naylaservice.id`, Document Root `nayla-staging/public`.
2. Buat database + user baru (langkah 3), mis. `nayla_staging`.
3. Upload aplikasi yang sama ke `~/nayla-staging` (langkah 4).
4. `.env` staging: sama seperti langkah 5, tetapi:

```
APP_ENV=staging
APP_DEBUG=false
APP_URL=https://staging.naylaservice.id
DB_DATABASE=nayla_nayla_staging
BACKUP_OFFSITE_DISK=
```

### Pindahkan data demo laptop ke staging

Data laptop (katalog + 20 pesanan dummy + 8 konsultasi) dipindah lewat backup terenkripsi.
PIN/pola dan sesi dikunci `APP_KEY` + `DEVICE_SECRET_KEY`, jadi staging **memakai kunci yang sama
dengan laptop** (tetap beda dari production).

**Di laptop:**

```bash
php artisan nayla:backup-key        # kalau .env laptop belum punya BACKUP_KEY; salin ke .env laptop
php artisan nayla:backup --no-prune
```

File muncul di `storage/app/backups/nayla-backup-....nsbk`.

**Di server (staging):**
1. Salin `APP_KEY`, `DEVICE_SECRET_KEY`, `BACKUP_KEY` dari `.env` laptop ke `~/nayla-staging/.env`.
2. Upload file `.nsbk` ke `~/nayla-staging/storage/app/backups/`.
3. Jalankan:

```bash
cd ~/nayla-staging
php artisan config:clear
php artisan nayla:backup-restore storage/app/backups/nayla-backup-....nsbk --database=nayla_nayla_staging --overwrite-current
```

4. Pindahkan foto: isi `storage/app/restore/<waktu>/` → `storage/app/private/` (File Manager).
5. `php artisan migrate --force` (kalau ada migrasi baru), lalu `php artisan config:cache`.
6. Login pakai akun yang sama dengan laptop.

Mau reset demo setelah dosen mencoba-coba? Ulangi langkah 3 dengan file `.nsbk` yang sama.

## Update aplikasi nanti

Coba dulu di staging; kalau aman, ulangi di production.


```bash
php artisan down
# upload file baru (tanpa .env dan storage/)
php artisan migrate --force
php artisan config:cache && php artisan route:cache && php artisan view:cache && php artisan event:cache
php artisan up
```
