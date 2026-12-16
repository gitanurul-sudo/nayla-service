{{-- Layout halaman Teknisi (Fase 3.2.7; CR-UJI-17 disamakan dengan Admin: tema gelap/terang, pesan status).
     Akun Teknisi dipakai bersama (D8): tidak ada sapaan personal. --}}
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    @include('partials.favicon')
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>@yield('title', 'Teknisi') | Nayla Service</title>

    @include('layouts.partials.theme-init')

    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=DM+Sans:wght@400;500;600;700&family=Manrope:wght@400;500;600;700;800&display=swap"
          rel="stylesheet">

    @vite([
        'resources/css/admin-dashboard.css',
        'resources/css/admin-pelanggan.css',
        'resources/css/admin-pesanan-form.css'
    ])
    <script src="{{ asset('vendor/lucide/lucide-0.468.0.min.js') }}" defer></script>
    @vite('resources/js/csp-actions.js')
</head>

<body>

@php($section = $navSection ?? '')

<div class="admin-layout">

    <aside class="sidebar" id="sidebar">

        <a href="{{ route('teknisi.dashboard') }}" class="sidebar-brand">
            <span class="brand-logo">N</span>
            <span class="brand-name">NAYLA <em>SERVICE</em></span>
        </a>

        <div class="sidebar-content">
            <p class="sidebar-label">TECHNICIAN SPACE</p>

            <nav class="sidebar-nav" aria-label="Navigasi teknisi">
                <a href="{{ route('teknisi.dashboard') }}" @class(['nav-item', 'active' => $section === 'dashboard']) @if ($section === 'dashboard') aria-current="page" @endif>
                    <i data-lucide="layout-grid" class="nav-icon"></i>
                    <span>Dashboard</span>
                </a>

                <a href="{{ route('teknisi.antrean') }}" @class(['nav-item', 'active' => $section === 'antrean']) @if ($section === 'antrean') aria-current="page" @endif>
                    <i data-lucide="list-checks" class="nav-icon"></i>
                    <span>Antrean</span>
                    @if ($queueCount > 0) <span class="nav-badge" aria-label="{{ $queueCount }} pesanan aktif">{{ $queueCount }}</span> @endif
                </a>

                <a href="{{ route('teknisi.riwayat') }}" @class(['nav-item', 'active' => $section === 'riwayat']) @if ($section === 'riwayat') aria-current="page" @endif>
                    <i data-lucide="history" class="nav-icon"></i>
                    <span>Riwayat Pekerjaan</span>
                </a>

                <a href="{{ route('teknisi.diagnosis') }}" @class(['nav-item', 'active' => $section === 'diagnosis']) @if ($section === 'diagnosis') aria-current="page" @endif>
                    <i data-lucide="stethoscope" class="nav-icon"></i>
                    <span>Diagnosis</span>
                </a>
            </nav>
        </div>

        <div class="sidebar-footer">
            <span class="admin-avatar">{{ auth()->user()->initials() }}</span>
            <div class="admin-identity">
                <strong>{{ auth()->user()->name }}</strong>
                <span>Akun Teknisi</span>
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
                        aria-label="Buka menu teknisi"
                        aria-expanded="false">
                    <i data-lucide="menu"></i>
                </button>

                <div>
                    <p class="top-date">{{ mb_strtoupper(now()->locale('id')->translatedFormat('l, j F Y')) }}</p>
                    <h1>@yield('heading', 'Teknisi')</h1>
                </div>
            </div>

            <div class="topbar-right">
                @include('layouts.partials.theme-toggle')
                <span class="profile-avatar">{{ auth()->user()->initials() }}</span>
            </div>
        </header>

        <main class="customers-page tech-page">
            @if (session('status') && ! ($hideFlash ?? false))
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

@stack('scripts')

</body>
</html>
