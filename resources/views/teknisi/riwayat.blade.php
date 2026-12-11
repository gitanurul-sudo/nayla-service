@extends('teknisi.layout', ['navSection' => 'riwayat'])

@php($tz = config('orders.number_timezone'))
@php($fmt = fn ($date) => $date->copy()->setTimezone($tz)->locale('id')->translatedFormat('j M Y, H:i'))

@section('title', 'Riwayat Pekerjaan')
@section('heading', 'Riwayat Pekerjaan')

@section('content')

    <section class="page-head">
        <p>Penugasan yang sudah berakhir{{ $period->isAll() ? '' : ' '.$period->phrase() }}. Baca saja: foto, PIN/pola, dan data pelanggan tertutup.</p>
    </section>

    @include('partials.date-filter-bar', ['period' => $period, 'route' => 'teknisi.riwayat'])

    <section class="customers-card">
        @if ($assignments->isEmpty())
            <div class="customers-empty"><p>{{ $period->isAll() ? 'Belum ada penugasan yang berakhir.' : 'Tidak ada penugasan yang berakhir '.$period->phrase().'.' }}</p></div>
        @else
            <div class="history-table-wrap tech-queue-wrap">
                <table class="history-table tech-queue">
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
                            <tr data-row-link="{{ route('teknisi.pesanan.show', $assignment->order) }}">
                                <td data-label="Nota"><a class="cell-link" href="{{ route('teknisi.pesanan.show', $assignment->order) }}">{{ $assignment->order->order_number }}</a></td>
                                <td data-label="Perangkat"><strong class="cell-strong">{{ $assignment->order->device_brand }} {{ $assignment->order->device_model }}</strong></td>
                                <td data-label="Mulai" class="muted">{{ $fmt($assignment->started_at) }}</td>
                                <td data-label="Berakhir" class="muted">{{ $fmt($assignment->ended_at) }}</td>
                                <td data-label="Alasan">{{ str_replace('_', ' ', (string) $assignment->end_reason) ?: '—' }}</td>
                                <td data-label="Status"><span class="pill pill-{{ $assignment->order->service_status->tone() }}">{{ $assignment->order->service_status->label() }}</span></td>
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

@push('scripts')
<script @nonce>
    document.addEventListener('click', (event) => {
        const row = event.target.closest('[data-row-link]');
        if (!row || event.target.closest('a, button')) return;
        window.location.href = row.dataset.rowLink;
    });
</script>
@endpush
