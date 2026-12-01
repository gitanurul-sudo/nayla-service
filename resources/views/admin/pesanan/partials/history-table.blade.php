{{-- Tabel riwayat servis (H1, H2). $orders = koleksi/paginator Order cabang login. --}}
@if ($orders->isEmpty())
    <p class="customers-description">Belum ada pesanan di cabang ini.</p>
@else
    <div class="history-table-wrap">
        <table class="history-table">
            <thead>
                <tr>
                    <th scope="col">Nomor Nota</th>
                    <th scope="col">Tanggal</th>
                    <th scope="col">Perangkat</th>
                    <th scope="col">Kebutuhan / Kategori</th>
                    <th scope="col">Status</th>
                </tr>
            </thead>
            <tbody>
                @foreach ($orders as $item)
                    <tr>
                        <td><a href="{{ route('admin.pesanan.show', $item) }}">{{ $item->order_number }}</a></td>
                        <td>{{ $item->created_at->copy()->setTimezone(config('orders.number_timezone'))->locale('id')->translatedFormat('j M Y') }}</td>
                        <td>{{ $item->device_brand }} {{ $item->device_model }}</td>
                        <td>
                            {{ \Illuminate\Support\Str::limit($item->initial_need, 60) }}
                            @if ($item->serviceCategory)
                                <br><small>{{ $item->serviceCategory->name }}</small>
                            @endif
                        </td>
                        <td>{{ $item->service_status->label() }}</td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    </div>
@endif
