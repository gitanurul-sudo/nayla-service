<?php

namespace Tests\Feature\Security;

use App\Modules\Orders\Models\Order;
use App\Modules\Orders\Services\AssignmentService;
use App\Modules\Users\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Vite;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/**
 * CSP follow-up (keputusan 1a 2a 3a 4a): halaman utama tiap area dirender dengan CSP ketat; semua
 * <script> inline membawa nonce request itu, script ber-src hanya dari server sendiri.
 */
class ContentSecurityPolicyTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        // Selalu pakai asset build (manifest), walau `npm run dev` sedang jalan di mesin ini.
        Vite::useHotFile(storage_path('framework/testing/no-vite-hot'));
    }

    private function assertCspCompliant(TestResponse $response, string $page): void
    {
        $this->assertSame(200, $response->status(), "{$page}: status {$response->status()} -> ".$response->headers->get('Location'));
        $policy = (string) $response->headers->get('Content-Security-Policy');
        $this->assertNotSame('', $policy, "{$page}: header CSP tidak ada");
        $this->assertSame(1, preg_match("/script-src 'self' 'nonce-([A-Za-z0-9+\/=]+)'/", $policy, $m), "{$page}: script-src tanpa nonce");
        $nonce = $m[1];
        $this->assertStringNotContainsString("script-src 'self' 'nonce-{$nonce}' 'unsafe-inline'", $policy);
        $this->assertStringNotContainsString('unsafe-eval', $policy);

        $html = $response->getContent();
        $this->assertDoesNotMatchRegularExpression('/<[a-z][^>]*\son[a-z]+\s*=\s*["\']/i', $html, "{$page}: ada handler inline");

        preg_match_all('/<script\b[^>]*>/i', $html, $tags);
        $this->assertNotEmpty($tags[0], "{$page}: tanpa script?");
        foreach ($tags[0] as $tag) {
            if (preg_match('/\ssrc="([^"]+)"/', $tag, $src)) {
                $this->assertMatchesRegularExpression('#^(/|'.preg_quote(url('/'), '#').')#', $src[1], "{$page}: script luar {$src[1]}");
                // Script modul Vite juga membawa nonce.
                if (str_contains($tag, 'type="module"')) {
                    $this->assertStringContainsString('nonce="'.$nonce.'"', $tag, "{$page}: modul Vite tanpa nonce");
                }
            } else {
                $this->assertStringContainsString('nonce="'.$nonce.'"', $tag, "{$page}: script inline tanpa nonce");
            }
        }
    }

    public function test_policy_is_strict_and_allows_only_known_hosts(): void
    {
        $policy = (string) $this->get('/login')->headers->get('Content-Security-Policy');

        foreach (["default-src 'self'", "object-src 'none'", "base-uri 'self'", "frame-ancestors 'none'",
            "form-action 'self' https://wa.me https://api.whatsapp.com", "img-src 'self' data: blob:", "connect-src 'self'"] as $directive) {
            $this->assertStringContainsString($directive, $policy);
        }
        $this->assertStringNotContainsString('unpkg', $policy);

        // Nonce berbeda tiap request.
        $again = (string) $this->get('/login')->headers->get('Content-Security-Policy');
        $this->assertNotSame($policy, $again);
    }

    public function test_public_and_staff_pages_are_csp_compliant(): void
    {
        foreach (['/login', route('customer.home'), url('/')] as $url) {
            $this->assertCspCompliant($this->get($url), $url);
        }

        $admin = User::factory()->admin()->create();
        $technician = User::factory()->teknisi()->create();
        $this->actingAs($admin);
        $order = Order::factory()->create(['order_number' => 'NS01-2612-0001']);
        app(AssignmentService::class)->assign($order, $technician, $admin);

        foreach (['admin.dashboard', 'admin.pesanan.create', 'admin.konsultasi', 'admin.transfer-stok', 'admin.laporan.cetak'] as $name) {
            $this->assertCspCompliant($this->get(route($name)), $name);
        }
        $this->assertCspCompliant($this->get(route('admin.pesanan.show', $order)), 'admin.pesanan.show');

        $this->actingAs($technician);
        $this->assertCspCompliant($this->get(route('teknisi.dashboard')), 'teknisi.dashboard');
        $this->assertCspCompliant($this->get(route('teknisi.pesanan.show', $order)), 'teknisi.pesanan.show');

        $this->actingAs(User::factory()->owner()->create());
        $this->assertCspCompliant($this->get(route('owner.dashboard')), 'owner.dashboard');
        $this->assertCspCompliant($this->get(route('owner.akun')), 'owner.akun');
    }
}
