<?php

namespace App\Support\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Vite;
use Symfony\Component\HttpFoundation\Response;

/**
 * Header keamanan (Slice 11A keputusan 5a; CSP follow-up keputusan 1a 2a 3a 4a; SRS §16.15).
 *
 * CSP: script hanya dari server sendiri + blok inline yang membawa nonce per request (`<script @nonce>`);
 * handler `onclick=` dilarang (pakai data-confirm). Style inline diizinkan (keputusan 3a).
 */
class SecurityHeaders
{
    /** @var array<string, string> */
    public const HEADERS = [
        'X-Frame-Options' => 'DENY',
        'X-Content-Type-Options' => 'nosniff',
        'Referrer-Policy' => 'strict-origin-when-cross-origin',
        'Permissions-Policy' => 'camera=(), microphone=(), geolocation=(), payment=(), usb=()',
        'Cross-Origin-Opener-Policy' => 'same-origin',
    ];

    /** Tujuan redirect form yang sah: catat kontak / kirim penawaran lalu buka WhatsApp. */
    private const FORM_TARGETS = ['https://wa.me', 'https://api.whatsapp.com'];

    private const FONT_CSS = ['https://fonts.googleapis.com', 'https://fonts.bunny.net'];

    private const FONT_FILES = ['https://fonts.gstatic.com', 'https://fonts.bunny.net'];

    public function handle(Request $request, Closure $next): Response
    {
        // Nonce dibuat sebelum view dirender; tag @vite dan <script @nonce> memakainya.
        $nonce = Vite::useCspNonce();

        $response = $next($request);

        foreach (self::HEADERS as $name => $value) {
            if (! $response->headers->has($name)) {
                $response->headers->set($name, $value);
            }
        }

        if (! $response->headers->has('Content-Security-Policy')) {
            $response->headers->set('Content-Security-Policy', $this->policy($nonce));
        }

        // Staging (web demo) jangan masuk Google, supaya pelanggan tidak nyasar ke sana.
        if (app()->environment('staging')) {
            $response->headers->set('X-Robots-Tag', 'noindex, nofollow');
        }

        // HSTS hanya lewat HTTPS di production (aman untuk development lokal http).
        if ($request->isSecure() && app()->isProduction()) {
            $response->headers->set('Strict-Transport-Security', 'max-age=31536000; includeSubDomains');
        }

        return $response;
    }

    private function policy(string $nonce): string
    {
        $hot = $this->viteDevServer();

        $directives = [
            'default-src' => ["'self'"],
            'script-src' => ["'self'", "'nonce-{$nonce}'", ...$hot],
            'style-src' => ["'self'", "'unsafe-inline'", ...self::FONT_CSS, ...$hot],
            'font-src' => ["'self'", 'data:', ...self::FONT_FILES],
            'img-src' => ["'self'", 'data:', 'blob:'],
            'connect-src' => ["'self'", ...$hot, ...array_map(fn ($url) => preg_replace('#^http#', 'ws', $url), $hot)],
            'object-src' => ["'none'"],
            'base-uri' => ["'self'"],
            'form-action' => ["'self'", ...self::FORM_TARGETS],
            'frame-ancestors' => ["'none'"],
        ];

        return implode('; ', array_map(
            fn (string $name, array $sources) => $name.' '.implode(' ', $sources),
            array_keys($directives),
            $directives,
        ));
    }

    /**
     * Saat `npm run dev` (file public/hot ada) browser memuat asset dari server Vite lokal.
     *
     * @return list<string>
     */
    private function viteDevServer(): array
    {
        if (app()->isProduction() || ! Vite::isRunningHot()) {
            return [];
        }

        $url = trim((string) @file_get_contents(public_path('hot')));

        return $url !== '' ? [$url] : [];
    }
}
