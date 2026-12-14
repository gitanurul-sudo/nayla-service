{{-- Tab grup Sparepart: dipakai semua halaman inventori (Admin & Owner lewat $ws). --}}
@php($tabs = [
    ['Katalog', 'sparepart', 'package', ['sparepart', 'sparepart.create', 'sparepart.show', 'sparepart.edit']],
    ['Stok Masuk', 'pembelian', 'package-plus', ['pembelian*']],
    ['Supplier', 'supplier', 'truck', ['supplier*']],
    ['Retur Supplier', 'retur-supplier', 'undo-2', ['retur-supplier*']],
    ['Transfer Stok', 'transfer-stok', 'arrow-left-right', ['transfer-stok*']],
    ['Kategori & Model HP', 'master-sparepart', 'tags', ['master-sparepart*']],
    ['Import Excel', 'sparepart.import', 'file-spreadsheet', ['sparepart.import*']],
    ['Harga Supplier', 'sparepart.harga-supplier', 'badge-percent', ['sparepart.harga-supplier*']],
])
<nav class="sub-tabs" aria-label="Menu sparepart">
    @foreach ($tabs as [$label, $route, $icon, $patterns])
        @php($active = $ws->routeIs(...$patterns))
        <a href="{{ $ws->route($route) }}" @class(['sub-tab', 'is-active' => $active]) @if ($active) aria-current="page" @endif
           @if ($route === 'sparepart.import') data-import-link @endif>
            <i data-lucide="{{ $icon }}"></i><span>{{ $label }}</span>
        </a>
    @endforeach
</nav>
