{{-- Navigasi sidebar Admin (satu sumber untuk semua halaman admin). --}}
@php
    $nav = [
        ['Dashboard', 'admin.dashboard', 'layout-grid', ['admin.dashboard']],
        ['Pesanan', 'admin.pesanan', 'file-text', ['admin.pesanan*', 'admin.perbaikan*', 'admin.update-status']],
        ['Review Diagnosis', 'admin.diagnosis', 'stethoscope', ['admin.diagnosis*']],
        ['Konsultasi', 'admin.konsultasi', 'message-square', ['admin.konsultasi*']],
        ['Pelanggan', 'admin.pelanggan', 'users-round', ['admin.pelanggan*']],
        ['Sparepart', 'admin.sparepart', 'package', ['admin.sparepart*', 'admin.master-sparepart*', 'admin.pembelian*', 'admin.supplier*', 'admin.retur-supplier*', 'admin.transfer-stok*']],
        ['Kategori Layanan', 'admin.kategori-layanan', 'tags', ['admin.kategori-layanan*']],
        ['Laporan', 'admin.laporan', 'chart-no-axes-column', ['admin.laporan*']],
        ['Tutup Toko', 'admin.tutup-toko', 'lock-keyhole', ['admin.tutup-toko*']],
        ['Audit Log', 'admin.audit', 'shield-check', ['admin.audit']],
    ];
@endphp
<nav class="sidebar-nav">
    @foreach ($nav as [$label, $route, $icon, $patterns])
        @php($active = request()->routeIs(...$patterns))
        <a href="{{ route($route) }}"
           @class(['nav-item', 'active' => $active])
           @if ($active) aria-current="page" @endif
           @if ($route === 'admin.tutup-toko') data-nav-closing @endif>
            <i data-lucide="{{ $icon }}" class="nav-icon"></i>
            <span>{{ $label }}</span>
            @if ($route === 'admin.diagnosis')
                <span class="nav-badge" data-diagnosis-badge data-url="{{ route('admin.diagnosis.jumlah') }}" hidden></span>
            @elseif ($route === 'admin.konsultasi')
                @yield('nav-konsultasi-count')
            @endif
        </a>
    @endforeach
</nav>
