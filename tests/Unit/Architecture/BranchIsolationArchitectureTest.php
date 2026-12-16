<?php

namespace Tests\Unit\Architecture;

use Illuminate\Support\Str;
use PHPUnit\Framework\TestCase;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;

/**
 * Aturan arsitektur isolasi cabang (ADR-001 §4.2, §7.4 butir 5–6).
 *
 * Global scope dan BranchScopedBuilder hanya melindungi akses lewat model
 * Eloquent ber-cabang. Tes ini memastikan kode modul bisnis tidak memakai jalur
 * yang melewatinya:
 *
 * 1. Di app/Modules dan routes: dilarang query mentah (DB::table, DB::select,
 *    DB::statement, …), ->toBase(), ->getQuery(), withoutGlobalScope(s),
 *    kecuali file terdaftar di BYPASS_EXCEPTIONS beserta alasannya. Pengecualian
 *    untuk tabel ber-cabang wajib memuat pembatasan branch_id secara eksplisit.
 * 2. Model untuk tabel yang wajib ber-cabang (ADR-001 §7.1) wajib memakai trait
 *    BelongsToBranch.
 * 3. branch_id tidak boleh ada di $fillable model mana pun.
 * 4. SystemBranchContext dilarang di lapisan HTTP (Controllers, Requests,
 *    Middleware, routes): cabang sistem tidak boleh berasal dari input pengguna.
 *
 * Tes ini tidak memakai database.
 */
class BranchIsolationArchitectureTest extends TestCase
{
    /**
     * Tabel dengan branch_id WAJIB (ADR-001 §7.1). Tabel yang masih
     * "tergantung keputusan" (OD-02/03/06/07) ditambahkan setelah diputuskan.
     */
    private const BRANCH_SCOPED_TABLES = [
        'orders',
        // T1 (Fase 3.2.3): urutan nomor nota per cabang (OD-03).
        'order_number_sequences',
        'payments',
        'stock_movements',
        'purchases',
        'supplier_return_outcomes',
        'supplier_returns',
        'warranty_items',
        'warranty_claims',
        'consultations',
        // Slice 2 (OD-19): urutan kode konsultasi per cabang.
        'consultation_number_sequences',
        // Inventori Dasar (OD-06): saldo stok per cabang.
        'stock_balances',
        // Slice 12C: tutup toko harian per cabang.
        'store_closings',
    ];

    /**
     * Pengecualian terdokumentasi: path relatif => [alasan, apakah menyentuh tabel ber-cabang].
     * Pengecualian dengan 'branch_scoped' => true wajib memuat "branch_id" di file tersebut.
     *
     * @var array<string, array{reason: string, branch_scoped: bool}>
     */
    private const BYPASS_EXCEPTIONS = [
        // Disetujui pemilik 2 Des 2026 (ADR-001 §8): Admin MELIHAT saldo stok tersedia semua
        // cabang aktif. Baca saja, hanya angka saldo; tanpa ledger/petugas. Diuji di
        // Tests\Feature\Inventory\InventoryBasicsTest.
        'app/Modules/Inventory/Queries/CrossBranchStock.php' => [
            'reason' => 'Admin melihat saldo stok tersedia sparepart di semua cabang aktif (baca saja).',
            'branch_scoped' => true,
        ],
        // Follow-up 2 Des 2026: pembersihan teknis foto konsultasi yatim (console, terjadwal).
        // Wajib melihat SEMUA cabang termasuk nonaktif agar foto cabang nonaktif tidak terhapus;
        // hanya membaca photo_path, tidak menampilkan data. SystemBranchContext tidak cocok
        // (hanya cabang aktif). Diuji di Tests\Feature\Security\FollowUpHardeningTest.
        // Slice 4 (2 Des 2026, keputusan 1a/5a): cek status publik tanpa login. Cabang diambil dari
        // kode di nomor nota dan wajib aktif; pesanan dibatasi branch_id cabang itu; lolos hanya bila
        // 4 digit WA cocok. Data minimal. Diuji di Tests\Feature\Tracking\PublicTrackingTest.
        'app/Modules/Tracking/Queries/PublicTracking.php' => [
            'reason' => 'Pelanggan cek status pesanan lewat nomor nota + 4 digit WA di cabang pemilik nota.',
            'branch_scoped' => true,
        ],
        // Slice 6 (2 Des 2026, keputusan 5a): ringkasan bayar di halaman cek status publik, hanya
        // untuk pesanan yang sudah lolos verifikasi PublicTracking; ledger dibatasi branch_id
        // pesanan itu; hanya angka ringkas. Diuji di Tests\Feature\Payments\PaymentFlowTest.
        'app/Modules/Payments/Queries/PublicPaymentSummary.php' => [
            'reason' => 'Pelanggan melihat status bayar & sisa tagihan pesanannya sendiri setelah verifikasi cek status.',
            'branch_scoped' => true,
        ],
        // Slice 9B (2 Des 2026, OD-09 keputusan 3a): klaim garansi lintas cabang. Nota asal hanya
        // dicari untuk pelanggan yang sama & Selesai (kolom ringkas); item garansi & hitungan klaim
        // dibaca dari semua cabang; klaim baru tetap ditulis di cabang staf.
        // Diuji di Tests\Feature\Warranties\WarrantyClaimTest::test_cross_branch_claim_counts_everywhere_and_costs_the_working_branch.
        'app/Modules/Orders/Queries/WarrantySourceLookup.php' => [
            'reason' => 'Admin cabang lain mencari nota asal klaim garansi milik pelanggan yang sama (baca ringkas).',
            'branch_scoped' => true,
        ],
        'app/Modules/Warranties/Queries/CrossBranchWarranty.php' => [
            'reason' => 'Item garansi nota asal & hitungan Klaim ke-N dibaca dari semua cabang (baca saja).',
            'branch_scoped' => true,
        ],
        'app/Modules/Consultations/Console/PruneOrphanConsultationPhotosCommand.php' => [
            'reason' => 'Cek keberadaan path foto konsultasi di semua cabang sebelum menghapus file yatim.',
            'branch_scoped' => true,
        ],
        // 16 Des 2026: Owner melihat & mengeluarkan perangkat yang login (akun sendiri + akun toko).
        // Tabel sessions tidak ber-cabang; dibatasi user_id, payload tidak dibaca, hanya Owner.
        // Diuji di Tests\Feature\Authentication\ActiveSessionsTest.
        'app/Modules/Users/Queries/ActiveSessions.php' => [
            'reason' => 'Baca/hapus baris tabel sessions per user_id untuk halaman Keamanan dan Akun Toko Owner.',
            'branch_scoped' => false,
        ],
    ];

    /**
     * Pola jalur yang melewati scope cabang.
     */
    private const BYPASS_PATTERNS = [
        'DB::table()' => '/\bDB::table\s*\(/',
        'DB raw query' => '/\bDB::(select|selectOne|selectResultSets|scalar|cursor|insert|update|delete|statement|unprepared|affectingStatement)\s*\(/',
        'DB::connection()' => '/\bDB::connection\s*\(/',
        '->toBase()' => '/->\s*toBase\s*\(/',
        '->getQuery()' => '/->\s*getQuery\s*\(/',
        'withoutGlobalScope(s)' => '/\bwithoutGlobalScopes?\s*\(/',
        'new Query\Builder' => '/new\s+\\\\?(Illuminate\\\\Database\\\\Query\\\\)?Builder\s*\(/',
        'injeksi koneksi database' => '/\b(DatabaseManager|ConnectionInterface|ConnectionResolverInterface|Illuminate\\\\Database\\\\Connection)\b/',
    ];

    /**
     * Pola yang bergantung pada isi string (dicek pada kode tanpa komentar,
     * string tetap utuh): resolusi koneksi database lewat container.
     */
    private const STRING_BYPASS_PATTERNS = [
        "app('db') / resolve('db')" => '/\b(app|resolve)\s*\(\s*[\'"]db(\.connection)?[\'"]/',
    ];

    /**
     * Pola terlarang di Blade view: view tidak boleh mengakses database langsung
     * maupun memakai konteks cabang sistem.
     */
    private const VIEW_PATTERNS = [
        'DB:: di view' => '/\bDB::/',
        "app('db') di view" => '/\b(app|resolve)\s*\(\s*[\'"]db/',
        'toBase/getQuery di view' => '/->\s*(toBase|getQuery)\s*\(/',
        'withoutGlobalScope(s) di view' => '/\bwithoutGlobalScopes?\s*\(/',
        'SystemBranchContext di view' => '/SystemBranchContext/',
    ];

    private static function root(string $path = ''): string
    {
        return dirname(__DIR__, 3).($path !== '' ? '/'.$path : '');
    }

    public function test_modules_and_routes_do_not_bypass_branch_scope(): void
    {
        $violations = [];

        foreach ([...self::phpFilesIn(self::root('app/Modules')), ...self::phpFilesIn(self::root('routes'))] as $file) {
            $relative = self::relative($file);

            if (array_key_exists($relative, self::BYPASS_EXCEPTIONS)) {
                continue;
            }

            foreach (self::bypassesIn(file_get_contents($file)) as $bypass) {
                $violations[] = "{$relative}: {$bypass} melewati isolasi cabang (pakai model BelongsToBranch, atau daftarkan pengecualian beralasan).";
            }
        }

        $this->assertSame([], $violations, implode(PHP_EOL, $violations));
    }

    public function test_views_do_not_access_the_database_directly(): void
    {
        $violations = [];

        foreach (self::filesIn(self::root('resources/views'), '.blade.php') as $file) {
            $code = file_get_contents($file);

            foreach (self::VIEW_PATTERNS as $label => $pattern) {
                if (preg_match($pattern, $code)) {
                    $violations[] = self::relative($file).": {$label}";
                }
            }
        }

        $this->assertSame([], $violations, implode(PHP_EOL, $violations));
    }

    public function test_documented_exceptions_are_valid(): void
    {
        foreach (self::BYPASS_EXCEPTIONS as $path => $exception) {
            $this->assertFileExists(self::root($path), "Pengecualian {$path} tidak lagi ada; hapus dari daftar.");
            $this->assertNotSame('', trim($exception['reason']), "Pengecualian {$path} wajib memiliki alasan.");

            if ($exception['branch_scoped']) {
                $this->assertStringContainsString(
                    'branch_id',
                    self::withoutComments(file_get_contents(self::root($path))),
                    "Pengecualian {$path} menyentuh tabel ber-cabang dan wajib membatasi branch_id secara eksplisit."
                );
            }
        }

        $this->assertTrue(true);
    }

    public function test_models_of_branch_scoped_tables_use_belongs_to_branch(): void
    {
        $violations = [];

        foreach (self::phpFilesIn(self::root('app/Modules')) as $file) {
            $model = self::modelInfo(file_get_contents($file));

            if ($model !== null && in_array($model['table'], self::BRANCH_SCOPED_TABLES, true) && ! $model['branchTrait']) {
                $violations[] = self::relative($file)." (tabel {$model['table']}) wajib memakai trait BelongsToBranch.";
            }
        }

        $this->assertSame([], $violations, implode(PHP_EOL, $violations));
    }

    public function test_branch_id_is_never_mass_assignable(): void
    {
        $violations = [];

        // app + model fixture test; contoh pelanggaran di tes arsitektur ini sendiri tidak ikut dipindai.
        foreach ([...self::phpFilesIn(self::root('app')), ...self::phpFilesIn(self::root('tests/Feature'))] as $file) {
            if (self::hasFillableBranchId(file_get_contents($file))) {
                $violations[] = self::relative($file).': branch_id tidak boleh ada di $fillable.';
            }
        }

        $this->assertSame([], $violations, implode(PHP_EOL, $violations));
    }

    public function test_system_branch_context_is_not_used_in_http_layer(): void
    {
        $violations = [];
        // View diperiksa terpisah di test_views_do_not_access_the_database_directly.
        $files = [...self::phpFilesIn(self::root('routes'))];

        foreach (self::phpFilesIn(self::root('app')) as $file) {
            if (preg_match('#/(Controllers|Requests|Middleware)/#', str_replace('\\', '/', $file))) {
                $files[] = $file;
            }
        }

        foreach ($files as $file) {
            if (str_contains(self::withoutComments(file_get_contents($file)), 'SystemBranchContext')) {
                $violations[] = self::relative($file).': SystemBranchContext dilarang di lapisan HTTP.';
            }
        }

        $this->assertSame([], $violations, implode(PHP_EOL, $violations));
    }

    public function test_scanners_detect_violations(): void
    {
        $code = <<<'PHP'
        <?php
        // DB::table('orders') di komentar diabaikan
        use Illuminate\Support\Facades\DB;

        class Order extends Model
        {
            protected $fillable = ['label', 'branch_id'];

            public function run(): void
            {
                DB::table('orders')->get();
                DB::select('select * from orders');
                DB::statement('truncate orders');
                Order::query()->toBase()->delete();
                Order::query()->getQuery()->delete();
                Order::withoutGlobalScopes()->get();
                $q = new \Illuminate\Database\Query\Builder($c);
                $text = 'DB::table("x")';
            }

            public function viaContainer(DatabaseManager $db): void
            {
                app('db')->table('orders')->delete();
            }
        }
        PHP;

        $this->assertSame(
            ['DB::table()', 'DB raw query', '->toBase()', '->getQuery()', 'withoutGlobalScope(s)', 'new Query\Builder', 'injeksi koneksi database', "app('db') / resolve('db')"],
            self::bypassesIn($code),
        );
        $this->assertSame(["app('db') / resolve('db')"], self::bypassesIn("<?php\nresolve('db.connection')->select('x');"));
        $this->assertSame(['table' => 'orders', 'branchTrait' => false], self::modelInfo($code));
        $this->assertTrue(self::hasFillableBranchId($code));

        $safe = <<<'PHP'
        <?php
        use App\Support\Branches\BelongsToBranch;

        class Payment extends Model
        {
            use BelongsToBranch;

            protected $fillable = ['amount'];

            public function total(): float
            {
                return DB::transaction(fn () => static::query()->sum(DB::raw('amount')));
            }
        }
        PHP;

        $this->assertSame([], self::bypassesIn($safe));

        $blade = "@php \$o = DB::table('orders')->get(); @endphp {{ app('db')->x }} {{ \$q->toBase() }} "
            .'{{ Order::withoutGlobalScopes()->count() }} @inject($s, SystemBranchContext::class)';
        $detected = array_keys(array_filter(self::VIEW_PATTERNS, fn (string $pattern) => (bool) preg_match($pattern, $blade)));
        $this->assertSame(array_keys(self::VIEW_PATTERNS), $detected);
        $this->assertSame(['table' => 'payments', 'branchTrait' => true], self::modelInfo($safe));
        $this->assertFalse(self::hasFillableBranchId($safe));
    }

    /**
     * @return list<string>
     */
    private static function bypassesIn(string $code): array
    {
        $found = [];
        $withoutStrings = self::withoutCommentsAndStrings($code);
        $withStrings = self::withoutComments($code);

        foreach (self::BYPASS_PATTERNS as $label => $pattern) {
            if (preg_match($pattern, $withoutStrings)) {
                $found[] = $label;
            }
        }

        foreach (self::STRING_BYPASS_PATTERNS as $label => $pattern) {
            if (preg_match($pattern, $withStrings)) {
                $found[] = $label;
            }
        }

        return $found;
    }

    /**
     * @return array{table: string, branchTrait: bool}|null
     */
    private static function modelInfo(string $code): ?array
    {
        $code = self::withoutComments($code);

        if (! preg_match('/\bclass\s+(\w+)\s+extends\s+(?:\\\\?[\w\\\\]*\\\\)?(Model|Authenticatable|Pivot)\b/', $code, $class)) {
            return null;
        }

        $table = preg_match('/\$table\s*=\s*[\'"]([A-Za-z0-9_]+)[\'"]/', $code, $explicit)
            ? $explicit[1]
            : Str::snake(Str::pluralStudly($class[1]));

        return [
            'table' => $table,
            'branchTrait' => (bool) preg_match('/\buse\s+(?:\\\\?App\\\\Support\\\\Branches\\\\)?BelongsToBranch\s*[;,{]/', $code),
        ];
    }

    private static function hasFillableBranchId(string $code): bool
    {
        $code = self::withoutComments($code);

        return (bool) preg_match('/\$fillable\s*=\s*\[[^\]]*[\'"]branch_id[\'"]/s', $code);
    }

    private static function withoutComments(string $code): string
    {
        $result = '';

        foreach (token_get_all($code) as $token) {
            if (is_array($token) && in_array($token[0], [T_COMMENT, T_DOC_COMMENT], true)) {
                continue;
            }
            $result .= is_array($token) ? $token[1] : $token;
        }

        return $result;
    }

    private static function withoutCommentsAndStrings(string $code): string
    {
        $result = '';

        foreach (token_get_all($code) as $token) {
            if (is_array($token) && in_array($token[0], [T_COMMENT, T_DOC_COMMENT], true)) {
                continue;
            }
            if (is_array($token) && $token[0] === T_CONSTANT_ENCAPSED_STRING) {
                $result .= "''";

                continue;
            }
            $result .= is_array($token) ? $token[1] : $token;
        }

        return $result;
    }

    /**
     * @return list<string>
     */
    private static function phpFilesIn(string $directory): array
    {
        return self::filesIn($directory, '.php');
    }

    /**
     * @return list<string>
     */
    private static function filesIn(string $directory, string $suffix): array
    {
        if (! is_dir($directory)) {
            return [];
        }

        $files = [];
        $iterator = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($directory, RecursiveDirectoryIterator::SKIP_DOTS));

        foreach ($iterator as $file) {
            if ($file->isFile() && str_ends_with($file->getFilename(), $suffix)) {
                $files[] = $file->getPathname();
            }
        }

        sort($files);

        return $files;
    }

    private static function relative(string $path): string
    {
        $root = str_replace('\\', '/', self::root()).'/';

        return str_replace($root, '', str_replace('\\', '/', $path));
    }
}
