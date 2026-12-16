{{--
    Kerangka bersama semua halaman Admin: sidebar, topbar, tombol tema gelap/terang.
    Layout modul (admin.pesanan.layout, admin.pelanggan.layout, admin.kategori-layanan.layout)
    hanya meneruskan ke sini agar tampilan seragam. Navigasi ada di partial admin-nav
    (di luar folder view modul, jadi view Customers tetap tidak menyebut route Orders — AR-2).

    Section: title, heading, content, main-class (bawaan customers-page), nav-konsultasi-count.
    Stack: styles (CSS tambahan per halaman), scripts.
--}}
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    @include('partials.favicon')
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>@yield('title', 'Admin') | Nayla Service Admin</title>

    @include('layouts.partials.theme-init')

    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=DM+Sans:wght@400;500;600;700&family=Manrope:wght@400;500;600;700;800&display=swap"
          rel="stylesheet">

    @vite([
        'resources/css/admin-dashboard.css',
        'resources/css/admin-pelanggan.css',
        'resources/css/admin-pesanan-form.css',
    ])
    @stack('styles')
    <script src="{{ asset('vendor/lucide/lucide-0.468.0.min.js') }}" defer></script>
    @vite('resources/js/csp-actions.js')
</head>

<body>

<div class="admin-layout">

    <aside class="sidebar" id="sidebar">

        <a href="{{ route('admin.dashboard') }}" class="sidebar-brand">
            <span class="brand-logo">N</span>
            <span class="brand-name">NAYLA <em>SERVICE</em></span>
        </a>

        <div class="sidebar-content">
            <p class="sidebar-label">ADMIN CONSOLE</p>
            @include('layouts.partials.admin-nav')
        </div>

        <div class="sidebar-footer">
            <span class="admin-avatar">{{ auth()->user()->initials() }}</span>
            <div class="admin-identity">
                <strong>{{ auth()->user()->name }}</strong>
                <span>Administrator</span>
            </div>
            @include('partials.staff-logout')
        </div>
    </aside>

    <div class="main-area">

        <header class="topbar">
            <div class="topbar-left">
                <button type="button"
                        id="mobileMenuBtn"
                        class="mobile-menu-btn"
                        aria-label="Buka menu admin"
                        aria-expanded="false">
                    <i data-lucide="menu"></i>
                </button>

                <div>
                    <p class="top-date">{{ mb_strtoupper(now()->locale('id')->translatedFormat('l, j F Y')) }}</p>
                    <h1>@yield('heading', 'Admin')</h1>
                </div>
            </div>

            <div class="topbar-right">
                @include('layouts.partials.theme-toggle')
                <span class="profile-avatar">{{ auth()->user()->initials() }}</span>
            </div>
        </header>

        <main class="@yield('main-class', 'customers-page')">
            @if (session('status'))
                <div class="customer-alert success" role="status">{{ session('status') }}</div>
            @endif

            @yield('content')
        </main>

    </div>
</div>

<div class="sidebar-overlay" id="sidebarOverlay"></div>

<script @nonce>
document.addEventListener('DOMContentLoaded', function () {
    const sidebar = document.getElementById('sidebar');
    const overlay = document.getElementById('sidebarOverlay');
    const menuButton = document.getElementById('mobileMenuBtn');

    function setSidebar(open) {
        sidebar.classList.toggle('open', open);
        overlay.classList.toggle('show', open);
        menuButton.setAttribute('aria-expanded', String(open));
    }

    menuButton.addEventListener('click', () => setSidebar(!sidebar.classList.contains('open')));
    overlay.addEventListener('click', () => setSidebar(false));
    document.addEventListener('keydown', event => { if (event.key === 'Escape') setSidebar(false); });

    function initializeIcons() {
        if (window.lucide) window.lucide.createIcons();
    }

    if (window.lucide) {
        initializeIcons();
    } else {
        window.addEventListener('load', initializeIcons, { once: true });
    }
});
</script>

<script @nonce>
// Badge antrean review diagnosis: cek tiap 60 detik, berhenti saat tab tersembunyi (keputusan 3b).
(function () {
    const badge = document.querySelector('[data-diagnosis-badge]');
    if (!badge) return;
    let timer = null;

    async function refresh() {
        try {
            const response = await fetch(badge.dataset.url, { headers: { 'Accept': 'application/json' }, credentials: 'same-origin' });
            if (!response.ok) return;
            const data = await response.json();
            badge.textContent = data.count;
            badge.hidden = data.count < 1;
        } catch (e) { /* coba lagi di siklus berikutnya */ }
    }

    function start() { if (!timer) { refresh(); timer = setInterval(refresh, 60000); } }
    function stop() { clearInterval(timer); timer = null; }

    document.addEventListener('visibilitychange', () => document.visibilityState === 'visible' ? start() : stop());
    if (document.visibilityState === 'visible') start();
})();
</script>

@stack('scripts')

</body>
</html>
