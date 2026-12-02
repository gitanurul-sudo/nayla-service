{{-- Pemakaian sparepart pesanan ini. Harga modal hanya untuk Admin ($showCost). --}}
@php($tzU = config('orders.number_timezone'))
@if ($usages->isEmpty())
    <p class="customers-description">Belum ada sparepart dipakai.</p>
@else
    <table class="history-table">
        <thead>
            <tr>
                <th>Waktu</th><th>Sparepart</th><th>Dipakai</th><th>Dikembalikan</th>
                @if ($showCost)<th>Harga modal</th>@endif
                <th>Oleh</th>
                @if ($canReturn)<th>Pengembalian</th>@endif
            </tr>
        </thead>
        <tbody>
            @foreach ($usages as $usage)
                <tr data-usage="{{ $usage->id }}">
                    <td>{{ $usage->created_at->copy()->setTimezone($tzU)->locale('id')->translatedFormat('j M, H:i') }}</td>
                    <td>{{ $usage->sparePart->name }}</td>
                    <td>{{ $usage->quantity }} pcs</td>
                    <td>
                        {{ $usage->returned_quantity ?: '—' }}
                        @foreach ($usage->returns as $return)
                            <br><small>{{ $return->quantity }} pcs {{ $return->to_damaged ? 'ke stok rusak' : 'ke stok' }} — {{ $return->reason }} ({{ $return->creator->name }})</small>
                        @endforeach
                    </td>
                    @if ($showCost)<td>{{ $usage->unit_cost === null ? '—' : 'Rp '.number_format($usage->unit_cost, 0, ',', '.') }}</td>@endif
                    <td>{{ $usage->creator->name }}</td>
                    @if ($canReturn)
                        <td>
                            @if ($usage->netQuantity() > 0)
                                <form method="POST" action="{{ route('admin.pesanan.pemakaian.kembali', [$order, $usage]) }}" class="lookup-form" style="flex-wrap:wrap;gap:4px">
                                    @csrf
                                    <input type="hidden" name="submission_token" value="{{ \Illuminate\Support\Str::uuid() }}">
                                    <input type="number" name="quantity" min="1" max="{{ $usage->netQuantity() }}" value="{{ $usage->netQuantity() }}" aria-label="Jumlah dikembalikan" style="width:70px" required>
                                    <select name="to_damaged" aria-label="Kembali ke">
                                        <option value="0">ke stok</option>
                                        <option value="1">ke stok rusak</option>
                                    </select>
                                    <input type="text" name="reason" maxlength="500" placeholder="Alasan" aria-label="Alasan pengembalian" required>
                                    <button type="submit" class="customer-btn ghost small">Kembalikan</button>
                                </form>
                            @else
                                —
                            @endif
                        </td>
                    @endif
                </tr>
            @endforeach
        </tbody>
    </table>
@endif
