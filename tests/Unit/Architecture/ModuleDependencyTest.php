<?php

namespace Tests\Unit\Architecture;

use PHPUnit\Framework\TestCase;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;

/**
 * Menjaga batas Modular Monolith (SRS §16.2, ARCH-01).
 *
 * - Setiap folder di app/Modules harus terdaftar di MODULE_DEPENDENCIES.
 * - Modul hanya boleh memakai modul lain yang diizinkan di peta.
 * - Peta dependency tidak boleh memiliki siklus (circular dependency).
 * - app/Support tidak boleh bergantung pada modul mana pun.
 * - Modul tidak boleh mengakses tabel milik modul lain secara langsung
 *   (DB::table, from, join, atau $table pada model).
 *
 * Mengubah peta ini berarti mengubah arsitektur dan memerlukan persetujuan.
 * Tes ini tidak memakai database.
 */
class ModuleDependencyTest extends TestCase
{
    /**
     * Modul => modul lain yang boleh dipakai.
     * Sumber: hasil Architecture Audit Fase 1 (bagian E).
     */
    private const MODULE_DEPENDENCIES = [
        'Authentication' => ['Users'],
        'Users' => [],
        'Customers' => [],
        // Slice 2: pencatat kontak (users) untuk riwayat upaya kontak (OD-19).
        'Consultations' => ['Users'],
        'Orders' => ['Customers', 'Users'],
        'Diagnosis' => ['Orders', 'Users', 'Inventory'],
        'Tracking' => ['Orders', 'Diagnosis', 'Users'],
        // Inventori Dasar: pencatat mutasi stok (users).
        'Inventory' => ['Orders', 'Users'],
        // Slice 5B: pencatat pemakaian/jejak perbaikan (users).
        'Repairs' => ['Orders', 'Diagnosis', 'Inventory', 'Users'],
        // Slice 5A: pencatat pembelian (users); stok lewat StockMovementService.
        'Purchases' => ['Inventory', 'Orders', 'Users'],
        'SupplierReturns' => ['Purchases', 'Inventory'],
        // Slice 6: pencatat transaksi/serah terima (users).
        'Payments' => ['Orders', 'Diagnosis', 'Users'],
        // Slice 7B: sparepart terpakai (Repairs), penawaran Rp 0 (Diagnosis), pencatat (Users).
        'Warranties' => ['Orders', 'Inventory', 'Diagnosis', 'Repairs', 'Users'],
        // Reports hanya membaca data dari modul lain.
        'Reports' => [
            'Users', 'Customers', 'Consultations', 'Orders', 'Diagnosis',
            'Repairs', 'Inventory', 'Purchases', 'SupplierReturns',
            'Payments', 'Warranties', 'Tracking',
        ],
    ];

    /**
     * Tabel => pemilik. 'Support' berarti hanya app/Support yang boleh
     * mengaksesnya langsung. Tabel baru wajib didaftarkan di sini saat
     * migration-nya dibuat (nama tabel yang belum diputuskan sengaja belum dicantumkan).
     */
    private const TABLE_OWNERS = [
        'users' => 'Users',
        'sessions' => 'Authentication',
        'password_reset_tokens' => 'Authentication',
        'customers' => 'Customers',
        'consultations' => 'Consultations',
        // Slice 2 (OD-19): urutan kode KS per cabang + riwayat upaya kontak.
        'consultation_number_sequences' => 'Consultations',
        'consultation_contact_attempts' => 'Consultations',
        'order_number_sequences' => 'Orders',
        'orders' => 'Orders',
        'order_photos' => 'Orders',
        'order_assignments' => 'Orders',
        'order_status_histories' => 'Orders',
        // T5 (Fase 3.2.3): histori prioritas (PRIO-1), koreksi (G12), akses perangkat (G1/TS-2-B).
        'order_priority_changes' => 'Orders',
        'order_corrections' => 'Orders',
        'order_device_accesses' => 'Orders',
        'device_handovers' => 'Orders',
        // Kategori layanan global (T2, Fase 3.2.2; D6). Tidak termasuk BRANCH_SCOPED_TABLES.
        'service_categories' => 'Orders',
        'diagnoses' => 'Diagnosis',
        'diagnosis_versions' => 'Diagnosis',
        'diagnosis_part_needs' => 'Diagnosis',
        'quotes' => 'Diagnosis',
        'quote_decisions' => 'Diagnosis',
        'spare_parts' => 'Inventory',
        'spare_part_categories' => 'Inventory',
        'stock_balances' => 'Inventory',
        'device_models' => 'Inventory',
        'spare_part_device_model' => 'Inventory',
        'stock_movements' => 'Inventory',
        // Slice 9A: transfer stok antar cabang.
        'stock_transfers' => 'Inventory',
        'stock_transfer_items' => 'Inventory',
        'payments' => 'Payments',
        'order_publications' => 'Tracking',
        'suppliers' => 'Purchases',
        'purchases' => 'Purchases',
        'purchase_items' => 'Purchases',
        'supplier_returns' => 'Purchases',
        'supplier_return_outcomes' => 'Purchases',
        'warranty_items' => 'Warranties',
        'warranty_claims' => 'Warranties',
        'repairs' => 'Repairs',
        'repair_logs' => 'Repairs',
        'part_usages' => 'Repairs',
        'part_returns' => 'Repairs',
        // Slice 12C: tutup toko harian (ber-cabang) & notifikasi database (lonceng Owner).
        'store_closings' => 'Reports',
        'notifications' => 'Reports',
        'audit_logs' => 'Support',
        // Fondasi cabang (ADR-001 §7, OD-01): hanya app/Support yang mengakses langsung.
        'branches' => 'Support',
    ];

    private static function appPath(string $path = ''): string
    {
        return dirname(__DIR__, 3).'/app'.($path !== '' ? '/'.$path : '');
    }

    public function test_every_module_folder_is_declared_in_the_dependency_map(): void
    {
        foreach ($this->existingModules() as $module) {
            $this->assertArrayHasKey(
                $module,
                self::MODULE_DEPENDENCIES,
                "Modul app/Modules/{$module} belum terdaftar di peta dependency."
            );
        }
    }

    public function test_dependency_map_only_references_known_modules(): void
    {
        foreach (self::MODULE_DEPENDENCIES as $module => $dependencies) {
            foreach ($dependencies as $dependency) {
                $this->assertArrayHasKey($dependency, self::MODULE_DEPENDENCIES, "{$module} -> {$dependency} tidak dikenal.");
                $this->assertNotSame($module, $dependency, "{$module} tidak perlu mendaftarkan dirinya sendiri.");
            }
        }

        foreach (self::TABLE_OWNERS as $table => $owner) {
            $this->assertTrue(
                $owner === 'Support' || array_key_exists($owner, self::MODULE_DEPENDENCIES),
                "Pemilik tabel {$table} ({$owner}) tidak dikenal."
            );
        }
    }

    public function test_dependency_map_has_no_cycles(): void
    {
        $this->assertSame([], self::findCycle(self::MODULE_DEPENDENCIES));
    }

    public function test_cycle_detector_detects_a_cycle(): void
    {
        $cycle = self::findCycle(['A' => ['B'], 'B' => ['C'], 'C' => ['A']]);

        $this->assertSame(['A', 'B', 'C', 'A'], $cycle);
    }

    public function test_modules_only_use_allowed_modules(): void
    {
        $violations = [];
        $actualGraph = [];

        foreach ($this->moduleFiles() as $module => $files) {
            $actualGraph[$module] ??= [];

            foreach ($files as $file) {
                foreach (self::referencedModules(file_get_contents($file)) as $used) {
                    if ($used === $module) {
                        continue;
                    }

                    $actualGraph[$module][] = $used;

                    if (! in_array($used, self::MODULE_DEPENDENCIES[$module] ?? [], true)) {
                        $violations[] = self::relative($file)." memakai modul {$used} (tidak diizinkan untuk {$module})";
                    }
                }
            }
        }

        $this->assertSame([], $violations, implode(PHP_EOL, $violations));

        $actualGraph = array_map(fn ($deps) => array_values(array_unique($deps)), $actualGraph);
        $this->assertSame([], self::findCycle($actualGraph), 'Ditemukan circular dependency pada kode.');
    }

    public function test_support_does_not_depend_on_modules(): void
    {
        $violations = [];

        foreach (self::phpFilesIn(self::appPath('Support')) as $file) {
            foreach (self::referencedModules(file_get_contents($file)) as $used) {
                $violations[] = self::relative($file)." memakai modul {$used}";
            }
        }

        $this->assertSame([], $violations, implode(PHP_EOL, $violations));
    }

    public function test_modules_do_not_access_tables_owned_by_other_modules(): void
    {
        $violations = [];

        foreach ($this->moduleFiles() as $module => $files) {
            foreach ($files as $file) {
                foreach (self::referencedTables(file_get_contents($file)) as $table) {
                    $owner = self::TABLE_OWNERS[$table] ?? null;

                    if ($owner === null) {
                        $violations[] = self::relative($file)." mengakses tabel '{$table}' yang belum terdaftar pemiliknya";
                    } elseif ($owner !== $module) {
                        $violations[] = self::relative($file)." mengakses tabel '{$table}' milik {$owner}";
                    }
                }
            }
        }

        $this->assertSame([], $violations, implode(PHP_EOL, $violations));
    }

    public function test_scanners_detect_violations(): void
    {
        $code = <<<'PHP'
        <?php
        namespace App\Modules\Inventory\Services;

        use App\Modules\Payments\Models\Payment;
        use Illuminate\Support\Facades\DB;

        // App\Modules\Reports\Ignored hanya komentar
        class Example
        {
            protected $table = 'stock_movements';

            public function run(): void
            {
                \App\Modules\Diagnosis\Models\Quote::query();
                DB::table('payments')->join('orders', 'a', '=', 'b')->get();
                $q->from("customers");
                $text = 'App\Modules\Tracking\NotCode';
            }
        }
        PHP;

        $this->assertSame(['Diagnosis', 'Inventory', 'Payments'], self::referencedModules($code));
        $this->assertSame(['customers', 'orders', 'payments', 'stock_movements'], self::referencedTables($code));
    }

    /**
     * Nama modul yang dirujuk kode melalui nama kelas (use / FQCN).
     * Komentar dan string diabaikan karena memakai tokenizer PHP.
     *
     * @return list<string>
     */
    private static function referencedModules(string $code): array
    {
        $modules = [];
        $tokens = token_get_all($code);

        foreach ($tokens as $index => $token) {
            if (! is_array($token) || ! in_array($token[0], [T_NAME_QUALIFIED, T_NAME_FULLY_QUALIFIED], true)) {
                continue;
            }

            $name = ltrim($token[1], '\\');

            if (preg_match('/^App\\\\Modules\\\\([A-Za-z0-9_]+)/', $name, $match)) {
                $modules[] = $match[1];
            } elseif ($name === 'App\\Modules') {
                // Group use seperti "use App\Modules\{...}" tidak bisa diperiksa dengan andal.
                $modules[] = '{group-use-tidak-diizinkan}';
            }
        }

        $modules = array_values(array_unique($modules));
        sort($modules);

        return $modules;
    }

    /**
     * Nama tabel yang diakses langsung melalui query builder atau properti $table.
     *
     * @return list<string>
     */
    private static function referencedTables(string $code): array
    {
        $withoutComments = '';

        foreach (token_get_all($code) as $token) {
            if (is_array($token) && in_array($token[0], [T_COMMENT, T_DOC_COMMENT], true)) {
                continue;
            }
            $withoutComments .= is_array($token) ? $token[1] : $token;
        }

        $patterns = [
            '/\b(?:table|from|join|leftJoin|rightJoin|crossJoin|joinSub|leftJoinSub)\s*\(\s*[\'"]([A-Za-z0-9_]+)[\'"]/',
            '/\$table\s*=\s*[\'"]([A-Za-z0-9_]+)[\'"]/',
        ];

        $tables = [];

        foreach ($patterns as $pattern) {
            preg_match_all($pattern, $withoutComments, $matches);
            array_push($tables, ...$matches[1]);
        }

        $tables = array_values(array_unique($tables));
        sort($tables);

        return $tables;
    }

    /**
     * Mengembalikan jalur siklus pertama yang ditemukan, atau [] jika tidak ada.
     *
     * @param  array<string, list<string>>  $graph
     * @return list<string>
     */
    private static function findCycle(array $graph): array
    {
        $state = [];
        $stack = [];

        $visit = function (string $node) use (&$visit, &$state, &$stack, $graph): array {
            $state[$node] = 'visiting';
            $stack[] = $node;

            foreach ($graph[$node] ?? [] as $next) {
                if (($state[$next] ?? null) === 'visiting') {
                    $start = array_search($next, $stack, true);

                    return [...array_slice($stack, $start), $next];
                }

                if (! isset($state[$next])) {
                    $cycle = $visit($next);

                    if ($cycle !== []) {
                        return $cycle;
                    }
                }
            }

            array_pop($stack);
            $state[$node] = 'done';

            return [];
        };

        foreach (array_keys($graph) as $node) {
            if (! isset($state[$node])) {
                $cycle = $visit($node);

                if ($cycle !== []) {
                    return $cycle;
                }
            }
        }

        return [];
    }

    /**
     * @return list<string>
     */
    private function existingModules(): array
    {
        $dirs = glob(self::appPath('Modules').'/*', GLOB_ONLYDIR) ?: [];

        return array_map('basename', $dirs);
    }

    /**
     * @return array<string, list<string>>
     */
    private function moduleFiles(): array
    {
        $files = [];

        foreach ($this->existingModules() as $module) {
            $files[$module] = self::phpFilesIn(self::appPath('Modules/'.$module));
        }

        return $files;
    }

    /**
     * @return list<string>
     */
    private static function phpFilesIn(string $directory): array
    {
        if (! is_dir($directory)) {
            return [];
        }

        $files = [];
        $iterator = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($directory, RecursiveDirectoryIterator::SKIP_DOTS));

        foreach ($iterator as $file) {
            if ($file->isFile() && $file->getExtension() === 'php') {
                $files[] = $file->getPathname();
            }
        }

        sort($files);

        return $files;
    }

    private static function relative(string $path): string
    {
        $root = str_replace('\\', '/', dirname(__DIR__, 3)).'/';

        return str_replace($root, '', str_replace('\\', '/', $path));
    }
}
