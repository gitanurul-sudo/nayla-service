@extends('admin.pesanan.layout')

@php($rupiah = fn (int $amount) => \App\Modules\Purchases\Models\Purchase::rupiah($amount))
@php($tz = config('orders.number_timezone'))

@section('title', 'Detail Pembelian')
@section('heading', 'Sparepart')

@section('content')

    <section class="customers-heading">
        <a href="{{ route('admin.pembelian') }}" class="customer-back">← Pembelian</a>
        <p class="eyebrow">PEMBELIAN {{ $purchase->purchased_on->locale('id')->translatedFormat('j F Y') }}</p>
        <h2>{{ $purchase->supplier?->name ?? 'Tanpa supplier' }}</h2>
        <p class="customers-description">
            Nota supplier: {{ $purchase->supplier_invoice ?? '—' }} ·
            @if ($purchase->order)
                Untuk nota <a href="{{ route('admin.pesanan.show', $purchase->order) }}" data-purchase-order>{{ $purchase->order->order_number }}</a> ·
            @endif
            Dicatat {{ $purchase->creator->name }}, {{ $purchase->created_at->copy()->setTimezone($tz)->locale('id')->translatedFormat('j M Y, H:i') }}
        </p>
    </section>

    <section class="customers-card customer-form-card">
        <table class="history-table">
            <thead><tr><th>Sparepart</th><th>Jumlah</th><th>Harga beli satuan</th><th>Subtotal</th></tr></thead>
            <tbody>
                @foreach ($purchase->items as $item)
                    <tr>
                        <td><a href="{{ route('admin.sparepart.show', $item->spare_part_id) }}">{{ $item->sparePart->name }}</a>{{ $item->sparePart->sku ? ' · '.$item->sparePart->sku : '' }}</td>
                        <td>{{ $item->quantity }} pcs</td>
                        <td>{{ $rupiah($item->unit_cost) }}</td>
                        <td>{{ $rupiah($item->subtotal()) }}</td>
                    </tr>
                @endforeach
            </tbody>
            <tfoot><tr><th colspan="3" style="text-align:right">Total</th><th data-purchase-total>{{ $rupiah($purchase->total) }}</th></tr></tfoot>
        </table>
        @if ($purchase->note)
            <p class="customers-description" style="margin-top:12px">Catatan: {{ $purchase->note }}</p>
        @endif
    </section>

@endsection
