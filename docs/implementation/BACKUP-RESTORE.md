# Backup & Restore — Nayla Service

Slice 11B (3 Des 2026; keputusan 3a 4a; SRS §16.14). Salinan luar server = Cloudflare R2 (OD-27, 11 Des 2026). Deploy: `docs/deployment/PANDUAN-DEPLOY.md`.

## Isi backup

| Bagian | Keterangan |
|---|---|
| `database.sql` | Seluruh tabel MySQL (struktur + data), dibuat PHP tanpa `mysqldump`, snapshot konsisten. |
| `files/` | Isi disk `local` = `storage/app/private` (foto penerimaan, foto konsultasi, dll). |
| `manifest.json` | Waktu, jumlah baris per tabel, sha256 dump. |

File akhir: `storage/app/backups/nayla-backup-YYYYMMDD-HHMMSS.nsbk`, **terenkripsi** AES-256-GCM dengan
`BACKUP_KEY`. Potongan yang diubah/terpotong ditolak saat dibuka.

Catatan: nilai akses perangkat (PIN/pola) di database sudah terenkripsi `DEVICE_SECRET_KEY`; backup
menyimpan ciphertext-nya. Mengosongkan nilai di database **tidak** menghapus salinan di backup lama
(TS-2) — backup lama hilang sendiri sesuai retensi.

## Pemasangan (sekali)

1. `php artisan nayla:backup-key` → salin baris `BACKUP_KEY=base64:...` ke `.env` server.
2. Simpan kunci yang sama di **password manager di luar server**. Tanpa kunci, backup tidak bisa dibuka.
   Kunci **berbeda** dari `APP_KEY` dan `DEVICE_SECRET_KEY`.
3. Pasang cron `* * * * * php /path/artisan schedule:run` (juga dipakai pembersihan foto).
4. Uji: `php artisan nayla:backup` → muncul file `.nsbk`.

## Jadwal & retensi

- Otomatis tiap hari **02:00 WIB** (`config/backup.php`), tidak tumpang tindih.
- Simpan backup terbaru per hari untuk **30 hari**, dan terbaru per bulan untuk **12 bulan**; sisanya dihapus.
- Gagal → tercatat di log (`backup.failed`). Periksa log mingguan.
- **Salinan luar server (R2):** bila `BACKUP_OFFSITE_DISK=offsite`, tiap backup dikirim ke bucket R2
  folder `nayla-backups/`. Retensi 30 harian + 12 bulanan berlaku **di R2**; di server cukup **3 backup
  terakhir** (tiap backup memuat semua foto, disk hosting terbatas).
- Kirim ke R2 gagal → backup lokal tetap disimpan dengan retensi penuh, log `backup.offsite_failed`,
  perintah berakhir gagal. Perbaiki kredensial R2 lalu jalankan `php artisan nayla:backup` lagi.
- Restore dari backup lama: unduh file `.nsbk` dari dashboard R2, lalu pakai perintah restore di bawah.

## Uji restore (disarankan tiap bulan)

1. Buat database kosong, mis. `nayla_restore_check` (user DB perlu hak penuh di database itu).
2. `php artisan nayla:backup-restore storage/app/backups/nayla-backup-....nsbk --database=nayla_restore_check`
3. File privat diekstrak ke `storage/app/restore/<waktu>/` (tidak menimpa storage asli).
4. Cek jumlah pesanan/pembayaran di database uji, lalu hapus database uji & folder restore.

## Restore darurat (server rusak / data terhapus)

1. Hentikan akses: `php artisan down`.
2. Ambil file `.nsbk` terakhir yang sehat (dari R2 bila server hilang) + `BACKUP_KEY` dari password manager; isi `.env` server baru
   (`APP_KEY` dan `DEVICE_SECRET_KEY` **harus sama** dengan server lama, kalau tidak data terenkripsi
   tidak terbaca).
3. Pulihkan ke database aplikasi:
   `php artisan nayla:backup-restore <file> --database=<db_aplikasi> --overwrite-current` (minta konfirmasi).
4. Pindahkan isi folder restore ke `storage/app/private/`.
5. `php artisan up`, cek login, satu nota, dan foto.
