{{-- Layout halaman Kategori Layanan (modul Orders). Gaya memakai admin-pelanggan.css yang sudah ada. --}}
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>@yield('title', 'Kategori Layanan') | Nayla Service Admin</title>

    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=DM+Sans:wght@400;500;600;700&family=Manrope:wght@400;500;600;700;800&display=swap"
          rel="stylesheet">

    @vite([
        'resources/css/admin-dashboard.css',
        'resources/css/admin-pelanggan.css'
    ])
    <script src="{{ asset('vendor/lucide/lucide-0.468.0.min.js') }}" defer></script>
    @vite('resources/js/csp-actions.js')
</head>

<body>

<div class="admin-layout">

    <!-- SIDEBAR -->
    <aside class="sidebar" id="sidebar">

        <a href="{{ route('admin.dashboard') }}" class="sidebar-brand">
            <span class="brand-logo">N</span>
            <span class="brand-name">NAYLA <em>SERVICE</em></span>
        </a>

        <div class="sidebar-content">
            <p class="sidebar-label">ADMIN CONSOLE</p>

            <nav class="sidebar-nav">

                <a href="{{ route('admin.dashboard') }}" class="nav-item">
                    <i data-lucide="layout-grid" class="nav-icon"></i>
                    <span>Dashboard</span>
                </a>

                <a href="{{ route('admin.pesanan') }}" class="nav-item">
                    <i data-lucide="file-text" class="nav-icon"></i>
                    <span>Pesanan</span>
                </a>

                <a href="{{ route('admin.diagnosis') }}" class="nav-item">
                    <i data-lucide="stethoscope" class="nav-icon"></i>
                    <span>Review Diagnosis</span>
                </a>

                <a href="{{ url('/admin/konsultasi') }}" class="nav-item">
                    <i data-lucide="message-square" class="nav-icon"></i>
                    <span>Konsultasi</span>
                </a>


                <a href="{{ route('admin.pelanggan') }}" class="nav-item">
                    <i data-lucide="users-round" class="nav-icon"></i>
                    <span>Pelanggan</span>
                </a>

                <a href="{{ route('admin.sparepart') }}" class="nav-item"><i data-lucide="package" class="nav-icon"></i><span>Sparepart</span></a>
                <a href="{{ route('admin.kategori-layanan') }}" class="nav-item active" aria-current="page">
                    <i data-lucide="tags" class="nav-icon"></i>
                    <span>Kategori Layanan</span>
                </a>

                <a href="{{ route('admin.laporan') }}" class="nav-item">
                    <i data-lucide="chart-no-axes-column" class="nav-icon"></i>
                    <span>Laporan</span>
                </a>

                <a href="{{ route('admin.audit') }}" class="nav-item">
                    <i data-lucide="shield-check" class="nav-icon"></i>
                    <span>Audit Log</span>
                </a>

            </nav>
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

    <!-- AREA UTAMA -->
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
                    <h1>Kategori Layanan</h1>
                </div>
            </div>

            <span class="profile-avatar">{{ auth()->user()->initials() }}</span>
        </header>

        <main class="customers-page">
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

</body>
</html>
