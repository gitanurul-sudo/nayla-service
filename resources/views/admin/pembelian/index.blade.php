@extends($ws->layout())

@php($rupiah = fn (int $amount) => \App\Modules\Purchases\Models\Purchase::rupiah($amount))

@section('title', 'Stok Masuk')
@section('heading', 'Sparepart')

@section('content')

    @include('admin.sparepart._tabs')

    <section class="page-head">
        <p>Barang datang dari pembelian ke supplier. Menambah stok cabang ini dan memperbarui harga modal. Tidak bisa diubah/dihapus; koreksi lewat penyesuaian stok beralasan.</p>
        <a href="{{ $ws->route('pembelian.create') }}" class="customer-btn primary"><i data-lucide="plus"></i><span>Catat Stok Masuk</span></a>
    </section>

    <section class="customers-card">
        <div class="table-toolbar">
            <form method="GET" action="{{ $ws->route('pembelian') }}" class="table-toolbar-form" role="search">
                <select id="supplier" name="supplier" class="toolbar-select" aria-label="Supplier">
                    <option value="">Semua supplier</option>
                    @foreach ($suppliers as $supplier)
                        <option value="{{ $supplier->id }}" @selected($supplierId === $supplier->id)>{{ $supplier->name }}</option>
                    @endforeach
                </select>
                <label class="toolbar-label" for="dari">Dari</label>
                <input type="date" id="dari" name="dari" value="{{ $from }}" class="toolbar-select toolbar-date">
                <label class="toolbar-label" for="sampai">sampai</label>
                <input type="date" id="sampai" name="sampai" value="{{ $until }}" class="toolbar-select toolbar-date">
                <button type="submit" class="period-apply">Terapkan</button>
                @if ($supplierId || $from || $until)
                    <a href="{{ $ws->route('pembelian') }}" class="toolbar-reset">Reset</a>
                @endif
            </form>
        </div>

        @if ($purchases->isEmpty())
            <p class="customers-description" style="padding:0 16px 16px">Belum ada pembelian.</p>
        @else
            <table class="history-table">
                <thead><tr><th>Tanggal</th><th>Supplier</th><th>Nota supplier</th><th>Item</th><th>Total</th><th>Oleh</th><th></th></tr></thead>
                <tbody>
                    @foreach ($purchases as $purchase)
                        <tr>
                            <td>{{ $purchase->purchased_on->locale('id')->translatedFormat('j M Y') }}</td>
                            <td>{{ $purchase->supplier?->name ?? '—' }}</td>
                            <td>{{ $purchase->supplier_invoice ?? '—' }}</td>
                            <td>{{ $purchase->items_count }}</td>
                            <td>{{ $rupiah($purchase->total) }}</td>
                            <td>{{ $purchase->creator->name }}</td>
                            <td><a href="{{ $ws->route('pembelian.show', $purchase) }}" class="customer-btn ghost small">Detail</a></td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
            @if ($purchases->hasPages())
                <nav class="customer-pagination" aria-label="Navigasi pembelian" style="margin:12px 16px">
                    @unless ($purchases->onFirstPage())<a href="{{ $purchases->previousPageUrl() }}" class="customer-btn small" rel="prev">Sebelumnya</a>@endunless
                    <span class="page-info">Halaman {{ $purchases->currentPage() }} dari {{ $purchases->lastPage() }}</span>
                    @if ($purchases->hasMorePages())<a href="{{ $purchases->nextPageUrl() }}" class="customer-btn small" rel="next">Berikutnya</a>@endif
                </nav>
            @endif
        @endif
    </section>

@endsection
