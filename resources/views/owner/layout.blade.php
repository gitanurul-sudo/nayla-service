{{-- Layout area Owner (Slice 10). Baca semua cabang; tanpa menu kerja harian Admin. --}}
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>@yield('title', 'Owner') | Nayla Service Owner</title>

    @include('layouts.partials.theme-init')

    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=DM+Sans:wght@400;500;600;700&family=Manrope:wght@400;500;600;700;800&display=swap"
          rel="stylesheet">

    @vite([
        'resources/css/admin-dashboard.css',
        'resources/css/admin-pelanggan.css',
        'resources/css/admin-pesanan-form.css',
        'resources/css/owner.css'
    ])
    <script src="{{ asset('vendor/lucide/lucide-0.468.0.min.js') }}" defer></script>
    @vite('resources/js/csp-actions.js')
</head>

<body>

<div class="admin-layout">

    <aside class="sidebar" id="sidebar">

        <a href="{{ route('owner.dashboard') }}" class="sidebar-brand">
            <span class="brand-logo">N</span>
            <span class="brand-name">NAYLA <em>SERVICE</em></span>
        </a>

        <div class="sidebar-content">
            <p class="sidebar-label">OWNER · SEMUA CABANG</p>

            <nav class="sidebar-nav">
                @php($onDashboard = request()->routeIs('owner.dashboard'))
                @php($onAudit = request()->routeIs('owner.audit'))
                <a href="{{ route('owner.dashboard') }}" @class(['nav-item', 'active' => $onDashboard]) @if ($onDashboard) aria-current="page" @endif>
                    <i data-lucide="layout-grid" class="nav-icon"></i>
                    <span>Ringkasan Cabang</span>
                </a>
                @php($onService = request()->routeIs('owner.layanan*'))
                <a href="{{ route('owner.layanan') }}" @class(['nav-item', 'active' => $onService]) @if ($onService) aria-current="page" @endif>
                    <i data-lucide="clipboard-list" class="nav-icon"></i>
                    <span>Laporan Service</span>
                </a>
                @php($onDaily = request()->routeIs('owner.laporan-harian'))
                <a href="{{ route('owner.laporan-harian') }}" @class(['nav-item', 'active' => $onDaily]) @if ($onDaily) aria-current="page" @endif>
                    <i data-lucide="calendar-check" class="nav-icon"></i>
                    <span>Laporan Harian</span>
                </a>
                @php($onStock = request()->routeIs('owner.stok*'))
                <a href="{{ route('owner.stok') }}" @class(['nav-item', 'active' => $onStock]) @if ($onStock) aria-current="page" @endif>
                    <i data-lucide="package" class="nav-icon"></i>
                    <span>Stok Sparepart</span>
                </a>
                <a href="{{ route('owner.audit') }}" @class(['nav-item', 'active' => $onAudit]) @if ($onAudit) aria-current="page" @endif>
                    <i data-lucide="shield-check" class="nav-icon"></i>
                    <span>Audit Log</span>
                </a>
                @php($onAccounts = request()->routeIs('owner.akun*'))
                <a href="{{ route('owner.kelola-stok') }}" class="nav-item" data-manage-stock>
                    <i data-lucide="store" class="nav-icon"></i>
                    <span>Kelola Stok Toko</span>
                </a>
                @php($onBranches = request()->routeIs('owner.cabang*'))
                <a href="{{ route('owner.akun') }}" @class(['nav-item', 'active' => $onAccounts]) @if ($onAccounts) aria-current="page" @endif>
                    <i data-lucide="users-round" class="nav-icon"></i>
                    <span>Akun Toko</span>
                </a>
                <a href="{{ route('owner.cabang') }}" @class(['nav-item', 'active' => $onBranches]) @if ($onBranches) aria-current="page" @endif>
                    <i data-lucide="building-2" class="nav-icon"></i>
                    <span>Cabang</span>
                </a>
                @php($onSecurity = request()->routeIs('owner.keamanan*'))
                <a href="{{ route('owner.keamanan') }}" @class(['nav-item', 'active' => $onSecurity]) @if ($onSecurity) aria-current="page" @endif>
                    <i data-lucide="shield-ellipsis" class="nav-icon"></i>
                    <span>Keamanan</span>
                </a>
                <a href="{{ route('password.change') }}" class="nav-item">
                    <i data-lucide="key-round" class="nav-icon"></i>
                    <span>Ganti Password</span>
                </a>
            </nav>
        </div>

        <div class="sidebar-footer">
            <span class="admin-avatar">{{ auth()->user()->initials() }}</span>
            <div class="admin-identity">
                <strong>{{ auth()->user()->name }}</strong>
                <span>Owner</span>
            </div>
            @include('partials.staff-logout')
        </div>
    </aside>

    <div class="main-area">

        <header class="topbar">
            <div class="topbar-left">
                <button type="button" id="mobileMenuBtn" class="mobile-menu-btn" aria-label="Buka menu owner" aria-expanded="false">
                    <i data-lucide="menu"></i>
                </button>
                <div>
                    <p class="top-date">{{ mb_strtoupper(now()->locale('id')->translatedFormat('l, j F Y')) }}</p>
                    <h1>@yield('heading', 'Owner')</h1>
                </div>
            </div>
            <div class="topbar-right">
                @include('layouts.partials.theme-toggle')
                <a href="{{ route('owner.notifikasi') }}" class="bell-link" data-bell aria-label="Notifikasi{{ $unreadNotifications ? ': '.$unreadNotifications.' belum dibaca' : '' }}">
                    <i data-lucide="bell"></i>
                    @if ($unreadNotifications)
                        <span class="bell-count" data-bell-count>{{ $unreadNotifications > 99 ? '99+' : $unreadNotifications }}</span>
                    @endif
                </a>
                <span class="profile-avatar">{{ auth()->user()->initials() }}</span>
            </div>
        </header>

        <main class="customers-page owner-page">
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

    if (window.lucide) {
        window.lucide.createIcons();
    } else {
        window.addEventListener('load', () => window.lucide && window.lucide.createIcons(), { once: true });
    }
});
</script>

@stack('scripts')

</body>
</html>
