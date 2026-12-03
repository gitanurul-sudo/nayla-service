<?php

namespace Tests\Unit\Architecture;

use PHPUnit\Framework\TestCase;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;

/**
 * CSP follow-up (keputusan 1a 2a 4a): view tidak boleh memakai sesuatu yang diblokir CSP ketat.
 *
 * 1. Tidak ada handler inline (onclick=, onsubmit=, ...); pakai data-confirm / data-print.
 * 2. Tiap <script> inline wajib `@nonce`; script ber-src hanya dari server sendiri (asset()/Vite).
 * 3. Tidak ada tautan javascript:.
 *
 * Tes ini tidak memakai database.
 */
class CspArchitectureTest extends TestCase
{
    /** Halaman bawaan Laravel yang tidak dipakai aplikasi (tanpa script). */
    private const IGNORED = ['welcome.blade.php'];

    /** @return array<string, string> path relatif => isi */
    private function views(): array
    {
        $root = dirname(__DIR__, 3).'/resources/views';
        $views = [];
        foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root)) as $file) {
            if ($file->isFile() && str_ends_with($file->getFilename(), '.blade.php') && ! in_array($file->getFilename(), self::IGNORED, true)) {
                $views[str_replace('\\', '/', substr($file->getPathname(), strlen($root) + 1))] = (string) file_get_contents($file->getPathname());
            }
        }

        return $views;
    }

    public function test_views_have_no_inline_event_handlers_or_javascript_urls(): void
    {
        $violations = [];
        foreach ($this->views() as $path => $content) {
            if (preg_match_all('/<[a-z][^>]*\son[a-z]+\s*=\s*["\']/i', $content, $m)) {
                $violations[] = $path.': '.implode(' | ', array_map(fn ($tag) => substr($tag, 0, 80), $m[0]));
            }
            if (stripos($content, 'javascript:') !== false) {
                $violations[] = $path.': javascript: URL';
            }
        }

        $this->assertSame([], $violations, "Handler inline diblokir CSP. Pakai data-confirm / data-print:\n".implode("\n", $violations));
    }

    public function test_inline_scripts_carry_nonce_and_external_scripts_are_self_hosted(): void
    {
        $violations = [];
        foreach ($this->views() as $path => $content) {
            preg_match_all('/<script\b[^>]*>/i', $content, $m);
            foreach ($m[0] as $tag) {
                if (preg_match('/\ssrc\s*=\s*"([^"]*)"/i', $tag, $src)) {
                    if (! str_starts_with($src[1], "{{ asset('") && ! str_starts_with($src[1], '/')) {
                        $violations[] = "{$path}: script dari luar server: {$src[1]}";
                    }
                } elseif (! str_contains($tag, '@nonce')) {
                    $violations[] = "{$path}: <script> inline tanpa @nonce";
                }
            }
        }

        $this->assertSame([], $violations, implode("\n", $violations));
    }
}
