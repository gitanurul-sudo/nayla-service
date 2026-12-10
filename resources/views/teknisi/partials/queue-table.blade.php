{{-- Tabel antrean akun Teknisi (AC-15). Tanpa data pelanggan di daftar. --}}
@php($tz = config('orders.number_timezone'))
<div class="history-table-wrap" style="padding: 0 16px">
    <table class="history-table">
        <thead>
            <tr>
                <th scope="col">Nomor Nota</th>
                <th scope="col">Prioritas</th>
                <th scope="col">Perangkat</th>
                <th scope="col">Keluhan</th>
                <th scope="col">Status</th>
                <th scope="col">Diterima</th>
            </tr>
        </thead>
        <tbody>
            @foreach ($orders as $order)
                <tr>
                    <td><a href="{{ route('teknisi.pesanan.show', $order) }}">{{ $order->order_number }}</a></td>
                    <td>
                        @if ($order->priority === \App\Modules\Orders\Enums\Priority::Tinggi)
                            <strong>{{ $order->priority->label() }}</strong>
                        @else
                            {{ $order->priority->label() }}
                        @endif
                    </td>
                    <td>{{ $order->device_brand }} {{ $order->device_model }} @include('partials.waiting-badge', ['order' => $order])</td>
                    <td>{{ \Illuminate\Support\Str::limit($order->complaint, 80) }}</td>
                    <td>
                        {{ $order->service_status->label() }}
                        @if (in_array($order->id, $awaitingCheck ?? [], true))
                            <br><small class="photo-badge" data-awaiting-check>Menunggu cek Admin</small>
                        @endif
                    </td>
                    <td>{{ $order->created_at->copy()->setTimezone($tz)->locale('id')->translatedFormat('j M Y, H:i') }}</td>
                </tr>
            @endforeach
        </tbody>
    </table>
</div>
