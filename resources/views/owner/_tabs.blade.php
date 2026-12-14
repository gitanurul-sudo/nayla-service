{{-- Tab menu owner: Laporan (pesanan + keuangan harian) dan Stok Sparepart (semua toko + stok masuk & bagi). --}}
@php($groups = [
    'laporan' => ['Menu laporan', [
        ['Pesanan Servis', 'owner.layanan', 'clipboard-list', ['owner.layanan*']],
        ['Keuangan Harian', 'owner.laporan-harian', 'calendar-check', ['owner.laporan-harian']],
    ]],
    'stok' => ['Menu stok sparepart', [
        ['Stok Semua Toko', 'owner.stok', 'package', ['owner.stok*']],
        ['Stok Masuk & Bagi', 'owner.bagi-stok', 'split', ['owner.bagi-stok*']],
    ]],
])
@php([$aria, $tabs] = $groups[$group])
<nav class="sub-tabs owner-tabs" aria-label="{{ $aria }}">
    @foreach ($tabs as [$label, $route, $icon, $patterns])
        @php($active = request()->routeIs(...$patterns))
        <a href="{{ route($route) }}" @class(['sub-tab', 'is-active' => $active]) @if ($active) aria-current="page" @endif>
            <i data-lucide="{{ $icon }}"></i><span>{{ $label }}</span>
        </a>
    @endforeach
</nav>
