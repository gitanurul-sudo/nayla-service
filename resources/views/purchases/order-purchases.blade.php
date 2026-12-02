@if ($orderPurchases->isNotEmpty())
    <section class="customers-card customer-form-card">
        <p class="field-label">SPAREPART DIBELI KHUSUS UNTUK NOTA INI</p>
        <table class="history-table">
            <thead><tr><th>Tanggal</th><th>Supplier</th><th>Barang</th><th>Total</th></tr></thead>
            <tbody>
                @foreach ($orderPurchases as $purchase)
                    <tr>
                        <td><a href="{{ route('admin.pembelian.show', $purchase) }}">{{ $purchase->purchased_on->locale('id')->translatedFormat('j M Y') }}</a></td>
                        <td>{{ $purchase->supplier?->name ?? '—' }}</td>
                        <td>{{ $purchase->items->map(fn ($item) => $item->sparePart->name.' ×'.$item->quantity)->join(', ') }}</td>
                        <td data-order-purchase-total>{{ \App\Modules\Purchases\Models\Purchase::rupiah($purchase->total) }}</td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    </section>
@endif
