{{-- Layout halaman sparepart/stok saat dibuka Owner untuk satu toko (Slice 13A). Isi halaman = view Admin yang sama. --}}
@php
    $currentBranch = $ws->branch();
    $storeBranches = \App\Support\Branches\Branch::query()->active()->orderBy('code')->get(['id', 'code', 'name']);
    $shortName = fn ($b) => preg_replace('/^Nayla Service\s*[–-]\s*/u', '', $b->name) ?: $b->name;
    $nav = [
        ['sparepart', 'package', 'Sparepart', ['sparepart*']],
        ['pembelian', 'shopping-cart', 'Pembelian', ['pembelian*']],
        ['transfer-stok', 'arrow-left-right', 'Transfer Stok', ['transfer-stok*']],
        ['retur-supplier', 'undo-2', 'Retur Supplier', ['retur-supplier*']],
        ['supplier', 'truck', 'Supplier', ['supplier*']],
        ['master-sparepart', 'tags', 'Kategori & Tipe HP', ['master-sparepart*']],
    ];
@endphp
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>@yield('title', 'Sparepart') · {{ $currentBranch->code }} | Nayla Service Owner</title>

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

    <aside class="sidebar" id="sidebar">

        <a href="{{ route('owner.dashboard') }}" class="sidebar-brand">
            <span class="brand-logo">N</span>
            <span class="brand-name">NAYLA <em>SERVICE</em></span>
        </a>

        <div class="sidebar-content">
            <a href="{{ route('owner.stok') }}" class="nav-item">
                <i data-lucide="arrow-left" class="nav-icon"></i>
                <span>Kembali ke Panel Owner</span>
            </a>

            <p class="sidebar-label">OWNER · KELOLA TOKO</p>
            <nav class="store-switch" aria-label="Pilih toko">
                @foreach ($storeBranches as $b)
                    <a href="{{ route('owner.toko.sparepart', ['branch' => $b->code]) }}"
                       @class(['store-switch-item', 'active' => $b->is($currentBranch)])
                       @if ($b->is($currentBranch)) aria-current="true" @endif
                       data-store-switch="{{ $b->code }}">
                        <b>{{ $b->code }}</b>
                        <span>{{ $shortName($b) }}</span>
                    </a>
                @endforeach
            </nav>

            <p class="sidebar-label">STOK {{ mb_strtoupper($shortName($currentBranch)) }}</p>
            <nav class="sidebar-nav">
                @foreach ($nav as [$name, $icon, $label, $patterns])
                    @php($active = $ws->routeIs(...$patterns))
                    <a href="{{ $ws->route($name) }}" @class(['nav-item', 'active' => $active]) @if ($active) aria-current="page" @endif>
                        <i data-lucide="{{ $icon }}" class="nav-icon"></i>
                        <span>{{ $label }}</span>
                    </a>
                @endforeach
            </nav>
        </div>

        <div class="sidebar-footer">
            <span class="admin-avatar">{{ auth()->user()->initials() }}</span>
            <div class="admin-identity">
                <strong>{{ auth()->user()->name }}</strong>
                <span>Owner · {{ $currentBranch->code }}</span>
            </div>
            @include('partials.staff-logout')
        </div>
    </aside>

    <div class="main-area">

        <header class="topbar">
            <div class="topbar-left">
                <button type="button" id="mobileMenuBtn" class="mobile-menu-btn" aria-label="Buka menu" aria-expanded="false">
                    <i data-lucide="menu"></i>
                </button>

                <div>
                    <p class="top-date">OWNER · {{ $currentBranch->code }} {{ mb_strtoupper($shortName($currentBranch)) }}</p>
                    <h1>@yield('heading', 'Sparepart')</h1>
                </div>
            </div>

            <span class="profile-avatar">{{ auth()->user()->initials() }}</span>
        </header>

        <main class="customers-page">
            <div class="owner-acting-banner" role="note">
                <i data-lucide="store"></i>
                <span>Anda mengelola stok <strong>{{ $currentBranch->name }}</strong> sebagai Owner. Semua perubahan tercatat atas nama Anda.</span>
            </div>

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
