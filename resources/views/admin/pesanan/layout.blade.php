{{-- Layout halaman Pesanan dari database (modul Orders, Fase 3.2.4+). --}}
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>@yield('title', 'Pesanan') | Nayla Service Admin</title>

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

                @php($onDashboard = request()->routeIs('admin.dashboard'))
                @php($onReports = request()->routeIs('admin.laporan*'))
                <a href="{{ route('admin.dashboard') }}" @class(['nav-item', 'active' => $onDashboard]) @if ($onDashboard) aria-current="page" @endif>
                    <i data-lucide="layout-grid" class="nav-icon"></i>
                    <span>Dashboard</span>
                </a>

                @php($onSparepart = request()->routeIs('admin.sparepart*', 'admin.master-sparepart*', 'admin.pembelian*', 'admin.supplier*', 'admin.retur-supplier*', 'admin.transfer-stok*'))
                @php($onDiagnosis = request()->routeIs('admin.diagnosis*'))
                @php($onAudit = request()->routeIs('admin.audit'))
                @php($onClosing = request()->routeIs('admin.tutup-toko*'))
                @php($onOrders = ! $onSparepart && ! $onDiagnosis && ! $onAudit && ! $onDashboard && ! $onReports && ! $onClosing)
                <a href="{{ route('admin.pesanan') }}" @class(['nav-item', 'active' => $onOrders]) @if ($onOrders) aria-current="page" @endif>
                    <i data-lucide="file-text" class="nav-icon"></i>
                    <span>Pesanan</span>
                </a>

                <a href="{{ route('admin.diagnosis') }}" @class(['nav-item', 'active' => $onDiagnosis]) @if ($onDiagnosis) aria-current="page" @endif>
                    <i data-lucide="stethoscope" class="nav-icon"></i>
                    <span>Review Diagnosis</span>
                    <span class="nav-badge" data-diagnosis-badge data-url="{{ route('admin.diagnosis.jumlah') }}" hidden></span>
                </a>

                <a href="{{ url('/admin/konsultasi') }}" class="nav-item">
                    <i data-lucide="message-square" class="nav-icon"></i>
                    <span>Konsultasi</span>
                </a>


                <a href="{{ route('admin.pelanggan') }}" class="nav-item">
                    <i data-lucide="users-round" class="nav-icon"></i>
                    <span>Pelanggan</span>
                </a>

                <a href="{{ route('admin.sparepart') }}" @class(['nav-item', 'active' => $onSparepart]) @if ($onSparepart) aria-current="page" @endif>
                    <i data-lucide="package" class="nav-icon"></i>
                    <span>Sparepart</span>
                </a>

                <a href="{{ route('admin.kategori-layanan') }}" class="nav-item">
                    <i data-lucide="tags" class="nav-icon"></i>
                    <span>Kategori Layanan</span>
                </a>

                <a href="{{ route('admin.laporan') }}" @class(['nav-item', 'active' => $onReports]) @if ($onReports) aria-current="page" @endif>
                    <i data-lucide="chart-no-axes-column" class="nav-icon"></i>
                    <span>Laporan</span>
                </a>

                <a href="{{ route('admin.tutup-toko') }}" @class(['nav-item', 'active' => $onClosing]) @if ($onClosing) aria-current="page" @endif data-nav-closing>
                    <i data-lucide="lock-keyhole" class="nav-icon"></i>
                    <span>Tutup Toko</span>
                </a>

                <a href="{{ route('admin.audit') }}" @class(['nav-item', 'active' => $onAudit]) @if ($onAudit) aria-current="page" @endif>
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
                    <h1>@yield('heading', 'Pesanan')</h1>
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
