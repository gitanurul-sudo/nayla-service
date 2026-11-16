<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Migrasi data Fase 3.2.1 — nomor WhatsApp pelanggan lama ke bentuk kanonik +62
 * (keputusan D9 dan G3; PHASE-3.2-ORDERS-SPEC.md §4.5). Struktur tabel tidak berubah.
 *
 * Prinsip:
 * - Seluruh baris diperiksa lebih dulu di dalam satu transaksi dengan baris dikunci.
 * - Bila ada satu saja nomor yang tidak dapat dikonversi (tanpa awalan Indonesia,
 *   nomor luar negeri, panjang tidak wajar), migration GAGAL sebelum menulis apa pun.
 *   Pesan error hanya memuat JUMLAH data bermasalah, tanpa nomor pribadi.
 * - Hanya kolom phone yang diubah, per primary key, dengan syarat nilai lama masih sama.
 *   Query builder (bukan Eloquent) sehingga updated_at tidak tersentuh.
 *
 * Aturan konversi sengaja ditulis ulang di sini (snapshot), bukan memanggil
 * App\Modules\Customers\Support\WhatsAppNumber, agar perilaku migration tidak berubah
 * bila aturan aplikasi berubah kelak. Kesetaraan keduanya diuji di
 * tests/Feature/Customers/NormalizeCustomerPhonesMigrationTest.php.
 */
return new class extends Migration
{
    private const MIN_DISPLAY_DIGITS = 8;

    private const MAX_DISPLAY_DIGITS = 14;

    public function up(): void
    {
        DB::transaction(function () {
            $rows = DB::table('customers')
                ->select(['id', 'phone'])
                ->orderBy('id')
                ->lockForUpdate()
                ->get();

            $plan = [];
            $invalid = 0;

            foreach ($rows as $row) {
                $canonical = $this->canonical((string) $row->phone);

                if ($canonical === null) {
                    $invalid++;

                    continue;
                }

                if ($canonical !== $row->phone) {
                    $plan[(int) $row->id] = [(string) $row->phone, $canonical];
                }
            }

            if ($invalid > 0) {
                throw new RuntimeException(
                    "Migrasi nomor WhatsApp pelanggan dibatalkan: {$invalid} data tidak dapat dikonversi ke format +62 "
                    .'(hanya awalan 08, 62, atau +62 yang diterima). Tidak ada data yang diubah. '
                    .'Perbaiki nomor tersebut lebih dulu, lalu jalankan ulang migration.'
                );
            }

            foreach ($plan as $id => [$old, $new]) {
                $affected = DB::table('customers')
                    ->where('id', $id)
                    ->where('phone', $old)
                    ->update(['phone' => $new]);

                if ($affected !== 1) {
                    throw new RuntimeException(
                        'Migrasi nomor WhatsApp pelanggan dibatalkan: pembaruan tidak mengenai tepat satu baris. '
                        .'Tidak ada data yang diubah.'
                    );
                }
            }
        });
    }

    /**
     * Sengaja tidak melakukan apa pun: konversi ke +62 bersifat satu arah. Bentuk asli
     * (08…, 62…, spasi) tidak disimpan, sehingga tidak dapat dikembalikan dengan aman.
     * Nomor +62 tetap valid dan ditampilkan sebagai 08… oleh aplikasi.
     */
    public function down(): void
    {
        //
    }

    private function canonical(string $value): ?string
    {
        $compact = preg_replace('/[\s\-]+/u', '', trim($value)) ?? '';

        if (preg_match('/^(?:\+62|62|0)(8\d*)$/', $compact, $matches) !== 1) {
            return null;
        }

        $displayDigits = strlen($matches[1]) + 1;

        if ($displayDigits < self::MIN_DISPLAY_DIGITS || $displayDigits > self::MAX_DISPLAY_DIGITS) {
            return null;
        }

        return '+62'.$matches[1];
    }
};
