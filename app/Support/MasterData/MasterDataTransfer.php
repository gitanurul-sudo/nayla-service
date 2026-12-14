<?php

namespace App\Support\MasterData;

use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * Pindahkan data master (katalog) dari laptop ke server baru, tanpa data transaksi/demo.
 *
 * Ikut: cabang (identitas saja), kategori layanan, kategori sparepart, model HP, sparepart + harga,
 * dan pasangan sparepart–model HP. Tidak ikut: akun, pelanggan, pesanan, stok, supplier, riwayat.
 *
 * Import hanya ke database yang belum dipakai (belum ada pesanan, pelanggan, sparepart, model HP,
 * stok, pembelian). Kategori bawaan migration diganti isi file. Cabang dicocokkan per kode: yang
 * sudah ada (NS01) tidak diubah status aktifnya; cabang baru masuk dalam keadaan NONAKTIF supaya
 * diaktifkan Owner lewat menu Cabang setelah akun admin cabang dibuat.
 */
final class MasterDataTransfer
{
    public const FORMAT = 1;

    private const CHUNK = 500;

    /** Tabel katalog yang dipindah apa adanya (urut sesuai foreign key). */
    private const CATALOG_TABLES = [
        'service_categories' => ['id', 'name', 'is_active', 'created_at', 'updated_at'],
        'spare_part_categories' => ['id', 'name', 'warranty_days', 'is_active', 'created_at', 'updated_at'],
        'device_models' => ['id', 'brand', 'name', 'is_active', 'created_at', 'updated_at'],
        'spare_parts' => [
            'id', 'spare_part_category_id', 'name', 'variant', 'sku', 'price_list_key', 'min_stock',
            'cost_price', 'shop_price', 'install_price', 'install_price_min', 'prices_updated_at',
            'is_active', 'created_at', 'updated_at',
        ],
        'spare_part_device_model' => ['spare_part_id', 'device_model_id'],
    ];

    private const BRANCH_COLUMNS = ['code', 'name', 'address', 'sells_parts'];

    /** Tabel yang wajib kosong di database tujuan (tanda server belum dipakai). */
    private const MUST_BE_EMPTY = [
        'orders', 'customers', 'consultations', 'spare_parts', 'device_models', 'spare_part_device_model',
        'stock_balances', 'stock_movements', 'purchases',
    ];

    /** @return array<string, int> jumlah baris per bagian */
    public function export(string $path): array
    {
        $tables = ['branches' => $this->rows('branches', self::BRANCH_COLUMNS, 'code')];
        foreach (self::CATALOG_TABLES as $table => $columns) {
            $tables[$table] = $this->rows($table, $columns, $columns[0] === 'id' ? 'id' : null);
        }

        $payload = json_encode($tables, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
        $document = json_encode([
            'app' => 'nayla-service',
            'kind' => 'master-data',
            'format' => self::FORMAT,
            'exported_at' => CarbonImmutable::now('Asia/Jakarta')->toIso8601String(),
            'sha256' => hash('sha256', $payload),
            'tables' => $tables,
        ], JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR);

        if (file_put_contents($path, $document) === false) {
            throw new RuntimeException("Tidak bisa menulis {$path}.");
        }

        return array_map('count', $tables);
    }

    /**
     * Baca & periksa file tanpa mengubah database.
     *
     * @return array<string, list<array<string, mixed>>>
     */
    public function read(string $path): array
    {
        $raw = is_file($path) ? file_get_contents($path) : false;
        if ($raw === false) {
            throw new RuntimeException("File {$path} tidak ditemukan.");
        }

        $document = json_decode($raw, true);
        if (! is_array($document) || ($document['kind'] ?? null) !== 'master-data' || ($document['app'] ?? null) !== 'nayla-service') {
            throw new RuntimeException('Ini bukan file data master Nayla Service.');
        }
        if (($document['format'] ?? null) !== self::FORMAT) {
            throw new RuntimeException('Versi file data master tidak dikenal.');
        }

        $tables = $document['tables'] ?? null;
        $expected = array_merge(['branches'], array_keys(self::CATALOG_TABLES));
        if (! is_array($tables) || array_keys($tables) !== $expected) {
            throw new RuntimeException('Isi file data master tidak lengkap.');
        }
        $payload = json_encode($tables, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
        if (! hash_equals((string) ($document['sha256'] ?? ''), hash('sha256', $payload))) {
            throw new RuntimeException('File data master rusak atau sudah diubah (sha256 tidak cocok).');
        }

        foreach ($tables as $table => $rows) {
            $columns = $table === 'branches' ? self::BRANCH_COLUMNS : self::CATALOG_TABLES[$table];
            foreach ($rows as $row) {
                if (! is_array($row) || array_keys($row) !== $columns) {
                    throw new RuntimeException("Kolom tabel {$table} di file tidak sesuai.");
                }
            }
        }

        return $tables;
    }

    /** @return list<string> tabel yang sudah berisi (import ditolak bila tidak kosong) */
    public function blockingTables(): array
    {
        return array_values(array_filter(self::MUST_BE_EMPTY, fn (string $table) => DB::table($table)->exists()));
    }

    /**
     * @param  array<string, list<array<string, mixed>>>  $tables  hasil read()
     * @return array{branches_added: list<string>, branches_kept: list<string>, counts: array<string, int>}
     */
    public function import(array $tables): array
    {
        $blocking = $this->blockingTables();
        if ($blocking !== []) {
            throw new RuntimeException('Database tujuan sudah dipakai (tabel berisi: '.implode(', ', $blocking).'). Import data master hanya untuk server baru.');
        }

        $result = DB::transaction(function () use ($tables): array {
            $added = [];
            $kept = [];
            foreach ($tables['branches'] as $branch) {
                if (DB::table('branches')->where('code', $branch['code'])->exists()) {
                    $kept[] = $branch['code'];

                    continue;
                }
                DB::table('branches')->insert($branch + ['is_active' => false, 'created_at' => now(), 'updated_at' => now()]);
                $added[] = $branch['code'];
            }

            // Kategori bawaan migration belum dipakai (pesanan & sparepart kosong): ganti isi file.
            DB::table('spare_part_categories')->delete();
            DB::table('service_categories')->delete();

            $counts = [];
            foreach (array_keys(self::CATALOG_TABLES) as $table) {
                foreach (array_chunk($tables[$table], self::CHUNK) as $chunk) {
                    DB::table($table)->insert($chunk);
                }
                $counts[$table] = count($tables[$table]);
            }

            return ['branches_added' => $added, 'branches_kept' => $kept, 'counts' => $counts];
        });

        // Daftar kategori & model HP di-cache per modul; server baru, jadi aman dikosongkan semua.
        Cache::flush();

        return $result;
    }

    /**
     * @param  list<string>  $columns
     * @return list<array<string, mixed>>
     */
    private function rows(string $table, array $columns, ?string $orderBy): array
    {
        $query = DB::table($table)->select($columns);
        $orderBy !== null ? $query->orderBy($orderBy) : $query->orderBy($columns[0])->orderBy($columns[1]);

        return $query->get()->map(fn ($row) => (array) $row)->all();
    }
}
