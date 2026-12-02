@extends('admin.pesanan.layout')

@php($rupiah = fn (int $amount) => \App\Modules\Purchases\Models\Purchase::rupiah($amount))

@section('title', 'Pembelian')
@section('heading', 'Sparepart')

@section('content')

    <section class="customers-heading customers-heading-row">
        <div>
            <a href="{{ route('admin.sparepart') }}" class="customer-back">← Katalog Sparepart</a>
            <p class="eyebrow">CABANG INI</p>
            <h2>Pembelian Sparepart</h2>
            <p class="customers-description">Pembelian menambah stok cabang ini dan memperbarui harga modal. Tidak bisa diubah/dihapus; koreksi lewat penyesuaian stok beralasan.</p>
        </div>
        <a href="{{ route('admin.pembelian.create') }}" class="customer-btn primary"><i data-lucide="plus"></i><span>Catat Pembelian</span></a>
    </section>

    <section class="customers-card">
        <form method="GET" action="{{ route('admin.pembelian') }}" class="lookup-form" style="padding:16px;flex-wrap:wrap">
            <div class="form-field">
                <label for="supplier">Supplier</label>
                <select id="supplier" name="supplier">
                    <option value="">Semua</option>
                    @foreach ($suppliers as $supplier)
                        <option value="{{ $supplier->id }}" @selected($supplierId === $supplier->id)>{{ $supplier->name }}</option>
                    @endforeach
                </select>
            </div>
            <div class="form-field">
                <label for="dari">Dari</label>
                <input type="date" id="dari" name="dari" value="{{ $from }}">
            </div>
            <div class="form-field">
                <label for="sampai">Sampai</label>
                <input type="date" id="sampai" name="sampai" value="{{ $until }}">
            </div>
            <button type="submit" class="customer-btn">Filter</button>
        </form>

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
                            <td><a href="{{ route('admin.pembelian.show', $purchase) }}" class="customer-btn ghost small">Detail</a></td>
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
