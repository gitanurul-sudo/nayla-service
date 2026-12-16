{{-- Kerangka halaman keamanan akun (2FA). Isi: section promo-label, promo-title, promo-text, card. --}}
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    @include('partials.favicon')
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>@yield('title') | Nayla Service</title>

    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=DM+Sans:wght@400;500;600;700&family=Manrope:wght@400;500;600;700;800&display=swap" rel="stylesheet">

    @vite('resources/css/auth.css')
    <script src="{{ asset('vendor/lucide/lucide-0.468.0.min.js') }}" defer></script>
    @vite('resources/js/csp-actions.js')
</head>
<body>
    <main class="auth-layout">
        <section class="auth-promo">
            <span class="auth-brand">
                <span class="brand-icon">N</span>
                <span>NAYLA <b>SERVICE</b></span>
            </span>
            <div class="promo-content">
                <div class="promo-label"><i data-lucide="shield-check"></i> @yield('promo-label', 'KEAMANAN AKUN')</div>
                <h1>@yield('promo-title')</h1>
                <p>@yield('promo-text')</p>
            </div>
            <div class="promo-footer">© 2026 Nayla Service. All rights reserved.</div>
        </section>

        <section class="auth-side">
            <div class="auth-card">
                @yield('card')
            </div>
        </section>
    </main>

    <script @nonce>
    document.addEventListener('DOMContentLoaded', () => {
        if (window.lucide) lucide.createIcons();
        else window.addEventListener('load', () => window.lucide && lucide.createIcons(), { once: true });
    });
    </script>
</body>
</html>
