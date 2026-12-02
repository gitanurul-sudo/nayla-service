<?php

namespace Tests\Feature\Customers;

use App\Modules\Orders\ViewComposers\CustomerLayoutNavigationComposer;
use App\Modules\Users\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Route;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use Tests\TestCase;

/**
 * AR-2: Customers tidak bergantung pada Orders, termasuk di view.
 * View Customers tidak boleh menyebut nama route, URL, atau kelas milik Orders;
 * tautan Orders disuntikkan OrdersServiceProvider lewat View Composer (T3).
 *
 * Catatan: `$moduleNavLinks` diberikan ke view layout, bukan ke view halaman yang
 * dikembalikan controller, sehingga assertViewHas() pada respons tidak dapat
 * memeriksanya. Hasil composer diperiksa lewat HTML sidebar.
 */
class CustomerViewsOrdersIndependenceTest extends TestCase
{
    use RefreshDatabase;

    /** View Customers relatif terhadap resources/views (dipakai CustomerController + layout). */
    private const REQUIRED_CUSTOMER_VIEWS = [
        'admin/pelanggan.blade.php',
        'admin/pelanggan/detail.blade.php',
        'admin/pelanggan/form.blade.php',
        'admin/pelanggan/layout.blade.php',
        'admin/pelanggan/partials/module-nav-links.blade.php',
    ];

    /**
     * Semua view Customers: halaman daftar + seluruh isi folder admin/pelanggan.
     * Path relatif terhadap resources/views, memakai '/'.
     *
     * @return list<string>
     */
    private static function customerViewFiles(): array
    {
        $root = resource_path('views');
        $files = ['admin/pelanggan.blade.php'];
        $iterator = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator($root.'/admin/pelanggan', RecursiveDirectoryIterator::SKIP_DOTS)
        );

        foreach ($iterator as $file) {
            if ($file->isFile() && str_ends_with($file->getFilename(), '.blade.php')) {
                $files[] = str_replace('\\', '/', substr($file->getPathname(), strlen($root) + 1));
            }
        }

        sort($files);

        return $files;
    }

    /**
     * Nama route dan URI tanpa parameter yang controller-nya milik Orders.
     *
     * @return array{names: list<string>, uris: list<string>}
     */
    private static function ordersRoutes(): array
    {
        $names = [];
        $uris = [];

        foreach (Route::getRoutes() as $route) {
            if (! str_starts_with($route->getActionName(), 'App\\Modules\\Orders\\')) {
                continue;
            }

            if ($route->getName() !== null) {
                $names[] = $route->getName();
            }

            if (! str_contains($route->uri(), '{')) {
                $uris[] = '/'.$route->uri();
            }
        }

        return ['names' => array_values(array_unique($names)), 'uris' => array_values(array_unique($uris))];
    }

    /**
     * @param  array{names: list<string>, uris: list<string>}  $routes
     * @return list<string>
     */
    private static function ordersReferencesIn(string $content, array $routes): array
    {
        $found = [];

        foreach ($routes['names'] as $name) {
            if (str_contains($content, "'{$name}'") || str_contains($content, "\"{$name}\"")) {
                $found[] = "route {$name}";
            }
        }

        // URI statis juga menangkap URL berparameter, mis. /admin/kategori-layanan/5/edit.
        foreach ($routes['uris'] as $uri) {
            if (preg_match('#'.preg_quote($uri, '#').'(?![A-Za-z0-9_-])#', $content)) {
                $found[] = "URL {$uri}";
            }
        }

        if (preg_match('/App\\\\+Modules\\\\+Orders/', $content)) {
            $found[] = 'kelas App\\Modules\\Orders';
        }

        return $found;
    }

    public function test_orders_route_detection_covers_known_routes(): void
    {
        $routes = self::ordersRoutes();

        foreach (['admin.pesanan', 'admin.audit', 'admin.kategori-layanan'] as $name) {
            $this->assertContains($name, $routes['names']);
        }

        $this->assertContains('/admin/pesanan', $routes['uris']);
        $this->assertNotContains('admin.pelanggan', $routes['names'], 'Route Pelanggan milik Customers.');
    }

    public function test_scanner_detects_violations(): void
    {
        $sample = <<<'BLADE'
            <a href="{{ route('admin.pesanan') }}">a</a>
            <a href="{{ url('/admin/kategori-layanan/5/edit') }}">b</a>
            @php(\App\Modules\Orders\Models\ServiceCategory::query())
            <a href="{{ route('admin.pelanggan') }}">milik Customers</a>
            BLADE;

        $this->assertSame(
            ['route admin.pesanan', 'URL /admin/kategori-layanan', 'kelas App\\Modules\\Orders'],
            self::ordersReferencesIn($sample, self::ordersRoutes()),
        );
    }

    public function test_customer_views_do_not_reference_orders(): void
    {
        $routes = self::ordersRoutes();
        $files = self::customerViewFiles();

        foreach (self::REQUIRED_CUSTOMER_VIEWS as $required) {
            $this->assertContains($required, $files, "View Customers {$required} wajib ikut dipindai.");
        }

        $violations = [];

        foreach ($files as $file) {
            $content = file_get_contents(resource_path('views/'.$file));
            $this->assertIsString($content, "View {$file} tidak dapat dibaca.");

            foreach (self::ordersReferencesIn($content, $routes) as $reference) {
                $violations[] = "resources/views/{$file} menyebut {$reference}";
            }
        }

        $this->assertSame([], $violations, implode(PHP_EOL, $violations));
    }

    public function test_orders_links_are_injected_into_customer_layout_in_sidebar_order(): void
    {
        $html = $this->actingAs(User::factory()->admin()->create())
            ->get(route('admin.pelanggan'))
            ->assertOk()
            ->getContent();

        $start = strpos($html, '<nav class="sidebar-nav">');
        $this->assertNotFalse($start, 'Sidebar tidak ditemukan.');
        $sidebar = substr($html, $start, (int) strpos($html, '</nav>', $start) - $start);

        $offset = 0;

        foreach (['admin.dashboard', 'admin.pesanan', 'admin.diagnosis', 'admin.konsultasi',
            'admin.pelanggan', 'admin.sparepart', 'admin.kategori-layanan', 'admin.laporan', 'admin.audit'] as $name) {
            $needle = 'href="'.route($name).'"';
            $position = strpos($sidebar, $needle, $offset);
            $this->assertNotFalse($position, "Tautan {$name} tidak ditemukan sesuai urutan sidebar.");
            $offset = $position + strlen($needle);
        }

        $this->assertStringNotContainsString('nav-count', $html, 'Badge pesanan statis tidak ditampilkan.');
    }

    public function test_composer_is_registered_for_customer_layout(): void
    {
        $this->assertSame('admin.pelanggan.layout', CustomerLayoutNavigationComposer::VIEW);
        $this->assertNotEmpty(
            app('events')->getListeners('composing: admin.pelanggan.layout'),
            'OrdersServiceProvider wajib mendaftarkan composer untuk layout Customers.',
        );
    }
}
