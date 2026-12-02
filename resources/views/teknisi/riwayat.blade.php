@extends('teknisi.layout', ['navSection' => 'riwayat'])

@php($tz = config('orders.number_timezone'))
@php($fmt = fn ($date) => $date->copy()->setTimezone($tz)->locale('id')->translatedFormat('j M Y, H:i'))

@section('title', 'Riwayat Pekerjaan')
@section('heading', 'Riwayat Pekerjaan')

@section('content')

    <section class="customers-heading">
        <p class="eyebrow">PENUGASAN BERAKHIR</p>
        <h2>Riwayat akun Teknisi</h2>
        <p class="customers-description">
            Baca-saja. Detail perangkat masih bisa dibuka; foto, PIN/pola, dan data pelanggan
            tertutup setelah penugasan berakhir.
        </p>
    </section>

    <section class="customers-card">
        @if ($assignments->isEmpty())
            <div class="customers-empty"><p>Belum ada penugasan yang berakhir.</p></div>
        @else
            <div class="history-table-wrap" style="padding: 0 16px">
                <table class="history-table">
                    <thead>
                        <tr>
                            <th scope="col">Nomor Nota</th>
                            <th scope="col">Perangkat</th>
                            <th scope="col">Mulai</th>
                            <th scope="col">Berakhir</th>
                            <th scope="col">Alasan berakhir</th>
                            <th scope="col">Status pesanan</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($assignments as $assignment)
                            <tr>
                                <td><a href="{{ route('teknisi.pesanan.show', $assignment->order) }}">{{ $assignment->order->order_number }}</a></td>
                                <td>{{ $assignment->order->device_brand }} {{ $assignment->order->device_model }}</td>
                                <td>{{ $fmt($assignment->started_at) }}</td>
                                <td>{{ $fmt($assignment->ended_at) }}</td>
                                <td>{{ str_replace('_', ' ', (string) $assignment->end_reason) ?: '—' }}</td>
                                <td>{{ $assignment->order->service_status->label() }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif

        <div class="customers-footer">
            <span>
                @if ($assignments->total() > 0)
                    Menampilkan {{ $assignments->firstItem() }}–{{ $assignments->lastItem() }} dari {{ $assignments->total() }} penugasan
                @else
                    Menampilkan 0 penugasan
                @endif
            </span>

            @if ($assignments->hasPages())
                <nav class="customer-pagination" aria-label="Navigasi halaman riwayat">
                    @if ($assignments->onFirstPage())
                        <span class="customer-btn small disabled" aria-disabled="true">Sebelumnya</span>
                    @else
                        <a href="{{ $assignments->previousPageUrl() }}" class="customer-btn small" rel="prev">Sebelumnya</a>
                    @endif
                    <span class="page-info">Halaman {{ $assignments->currentPage() }} dari {{ $assignments->lastPage() }}</span>
                    @if ($assignments->hasMorePages())
                        <a href="{{ $assignments->nextPageUrl() }}" class="customer-btn small" rel="next">Berikutnya</a>
                    @else
                        <span class="customer-btn small disabled" aria-disabled="true">Berikutnya</span>
                    @endif
                </nav>
            @endif
        </div>
    </section>

@endsection
