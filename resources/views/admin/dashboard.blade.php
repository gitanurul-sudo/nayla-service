{{-- Dashboard Admin dari database, hanya cabang login (Slice 8A). Menggantikan halaman dummy. --}}
@extends('admin.pesanan.layout')

@php
    use App\Modules\Orders\Enums\ServiceStatus;
    use App\Modules\Payments\Models\Payment;
    use App\Modules\Reports\Queries\StuckOrders;

    $tz = config('orders.number_timezone');
    // Pencarian tabel ikut dibawa saat ganti periode, dan sebaliknya (FR-ADM-DSH-06).
    $tableQuery = array_filter(['q' => $keyword, 'status' => $status?->value]);
@endphp

@section('title', 'Dashboard')
@section('heading', 'Dashboard')

@section('content')

    <section class="page-head">
        <p>Ringkasan <strong>{{ auth()->user()->branch?->name ?? 'cabang ini' }}</strong></p>
        <a href="{{ route('admin.pesanan.create') }}" class="customer-btn primary">
            <i data-lucide="plus"></i>
            <span>Tambah pesanan</span>
        </a>
    </section>

    @include('reports.period-bar', ['route' => 'admin.dashboard', 'carry' => $tableQuery])

    <div class="section-caption">
        <span>STATUS PESANAN</span>
        <span class="section-caption-meta" data-period-label>{{ $period->label() }}</span>
    </div>
    {{-- Urut alur: masuk → diproses → siap diambil → selesai. Tiga status proses digabung jadi satu kartu. --}}
    @php($snap = $cards['snapshot'])
    <section class="customer-stats stats-row dash-stats dash-flow" aria-label="Kartu status pesanan">
        <article class="customer-stat-card">
            <div class="stat-head"><span class="stat-label">PESANAN MASUK</span><span class="stat-glyph tone-info"><i data-lucide="inbox"></i></span></div>
            <strong data-card="received">{{ $cards['received'] }}</strong>
            <span>diterima</span>
        </article>
        <article class="customer-stat-card">
            <div class="stat-head"><span class="stat-label">DIPROSES</span><span class="stat-glyph tone-purple"><i data-lucide="wrench"></i></span></div>
            <strong data-card="in_progress">{{ $snap['dalam_pemeriksaan'] + $snap['menunggu_persetujuan'] + $snap['dalam_perbaikan'] }}</strong>
            <span class="flow-split">
                <span data-card="dalam_pemeriksaan">{{ $snap['dalam_pemeriksaan'] }}</span> diperiksa ·
                <span data-card="menunggu_persetujuan">{{ $snap['menunggu_persetujuan'] }}</span> tunggu ACC ·
                <span data-card="dalam_perbaikan">{{ $snap['dalam_perbaikan'] }}</span> diperbaiki
            </span>
        </article>
        <article class="customer-stat-card">
            <div class="stat-head"><span class="stat-label">SIAP DIAMBIL</span><span class="stat-glyph tone-success"><i data-lucide="package-check"></i></span></div>
            <strong data-card="siap_diambil">{{ $snap['siap_diambil'] }}</strong>
            <span>menunggu pelanggan</span>
        </article>
        <article class="customer-stat-card">
            <div class="stat-head"><span class="stat-label">SELESAI</span><span class="stat-glyph tone-accent"><i data-lucide="circle-check"></i></span></div>
            <strong data-card="completed">{{ $cards['completed'] }}</strong>
            <span>lunas &amp; diserahkan</span>
        </article>
    </section>

    <div class="section-caption"><span>PEMASUKAN KAS</span><span class="section-caption-meta">per tanggal bayar</span></div>
    <section class="customer-stats dash-stats" aria-label="Pemasukan kas">
        <article class="customer-stat-card">
            <div class="stat-head"><span class="stat-label">BRUTO</span><span class="stat-glyph"><i data-lucide="wallet"></i></span></div>
            <strong data-cash="gross">{{ Payment::rupiah($cash['gross']) }}</strong>
            <span>{{ $cash['count'] }} pembayaran, termasuk DP</span>
        </article>
        <article class="customer-stat-card">
            <div class="stat-head"><span class="stat-label">REFUND</span><span class="stat-glyph tone-danger"><i data-lucide="undo-2"></i></span></div>
            <strong data-cash="refund">{{ Payment::rupiah($cash['refund']) }}</strong>
            <span>dikembalikan ke pelanggan</span>
        </article>
        <article class="customer-stat-card is-highlight">
            <div class="stat-head"><span class="stat-label">BERSIH</span><span class="stat-glyph tone-accent"><i data-lucide="banknote"></i></span></div>
            <strong data-cash="net">{{ $cash['net'] < 0 ? '−' : '' }}{{ Payment::rupiah(abs($cash['net'])) }}</strong>
            <span>bruto − refund</span>
        </article>
    </section>

    {{-- Pesanan macet (Slice 12B): > 7 hari tanpa update, siap diambil > 30 hari. Hanya tampil bila ada. --}}
    @if ($stuck->isNotEmpty())
        <section class="customers-card stuck-card" id="pesanan-macet" data-stuck-panel>
            <div class="table-toolbar">
                <p class="table-toolbar-title">Pesanan Macet <span class="stuck-count">{{ $stuck->count() }}</span></p>
                <span class="stuck-hint">&gt; {{ StuckOrders::IDLE_DAYS }} hari tanpa update · siap diambil &gt; {{ StuckOrders::UNCLAIMED_DAYS }} hari. Mohon ditindaklanjuti.</span>
            </div>
            <div class="history-table-wrap" style="padding: 0 16px">
                <table class="history-table">
                    <thead>
                        <tr>
                            <th scope="col">Nomor Nota</th>
                            <th scope="col">Pelanggan</th>
                            <th scope="col">Perangkat</th>
                            <th scope="col">Status</th>
                            <th scope="col">Alasan</th>
                            <th scope="col" class="num">Lama</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($stuck as $order)
                            <tr data-stuck-order="{{ $order->order_number }}">
                                <td><a class="cell-link" href="{{ route('admin.pesanan.show', $order) }}">{{ $order->order_number }}</a></td>
                                <td>{{ $order->customer?->name }}</td>
                                <td>{{ $order->device_brand }} {{ $order->device_model }} @include('partials.waiting-badge', ['order' => $order])</td>
                                <td><span class="pill pill-{{ $order->service_status->tone() }}">{{ $order->service_status->label() }}</span></td>
                                <td class="muted">{{ $order->stuck_reason === 'belum_diambil' ? 'Belum diambil pelanggan' : 'Status tidak berubah' }}</td>
                                <td class="num"><span @class(['pill', 'pill-danger' => $order->stuck_days >= 14, 'pill-warning' => $order->stuck_days < 14])>{{ $order->stuck_days }} hari</span></td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </section>
    @endif

    <section class="customers-card" id="pesanan-terbaru">
        <div class="table-toolbar">
            <p class="table-toolbar-title">Pesanan Terbaru</p>
            <form method="GET" action="{{ route('admin.dashboard') }}#pesanan-terbaru" class="table-toolbar-form" role="search">
                @foreach ($period->query() as $name => $value)
                    <input type="hidden" name="{{ $name }}" value="{{ $value }}">
                @endforeach
                <div class="toolbar-search">
                    <i data-lucide="search" aria-hidden="true"></i>
                    <label class="sr-only" for="q">Cari nota, model, nama, atau nomor HP</label>
                    <input type="search" id="q" name="q" maxlength="100" value="{{ $keyword }}" placeholder="Cari nota, model, nama, nomor HP">
                </div>
                <label class="sr-only" for="status">Status</label>
                <select id="status" name="status" class="toolbar-select">
                    <option value="">Semua status</option>
                    @foreach ($statuses as $option)
                        <option value="{{ $option->value }}" @selected($status === $option)>{{ $option->label() }}</option>
                    @endforeach
                </select>
                <button type="submit" class="period-apply">Terapkan</button>
            </form>
        </div>

        @if ($latest->isEmpty())
            <div class="customers-empty">
                <p>{{ $keyword !== '' || $status ? 'Tidak ada pesanan yang cocok.' : 'Belum ada pesanan di cabang ini.' }}</p>
            </div>
        @else
            <div class="history-table-wrap" style="padding: 0 16px">
                <table class="history-table">
                    <thead>
                        <tr>
                            <th scope="col">Nomor Nota</th>
                            <th scope="col">Diterima</th>
                            <th scope="col">Pelanggan</th>
                            <th scope="col">Perangkat</th>
                            <th scope="col">Status</th>
                            <th scope="col" class="num">Biaya</th>
                            <th scope="col">Pembayaran</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($latest as $order)
                            @php($bill = $billing[$order->id])
                            <tr data-latest-order="{{ $order->order_number }}">
                                <td><a class="cell-link" href="{{ route('admin.pesanan.show', $order) }}">{{ $order->order_number }}</a></td>
                                <td class="muted">{{ $order->created_at->copy()->setTimezone($tz)->locale('id')->translatedFormat('j M Y, H:i') }}</td>
                                <td>{{ $order->customer->name }}<span class="cell-sub">{{ $order->customer->displayPhone() }}</span></td>
                                <td>{{ $order->device_brand }} {{ $order->device_model }} @include('partials.waiting-badge', ['order' => $order])</td>
                                <td><span class="pill pill-{{ $order->service_status->tone() }}">{{ $order->service_status->label() }}</span></td>
                                <td data-total class="num">@if ($bill['total'] === null)<span class="muted">Belum Ditentukan</span>@else{{ Payment::rupiah($bill['total']) }}@endif</td>
                                <td><span class="pill pill-{{ $bill['status']->tone() }}">{{ $bill['status']->label() }}</span></td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif

        @if ($latest->hasPages())
            <div class="customers-footer">
                <span>Halaman {{ $latest->currentPage() }} dari {{ $latest->lastPage() }}</span>
                <nav class="customer-pagination" aria-label="Navigasi pesanan terbaru">
                    @if (! $latest->onFirstPage())
                        <a href="{{ $latest->previousPageUrl() }}#pesanan-terbaru" class="customer-btn small" rel="prev">Sebelumnya</a>
                    @endif
                    @if ($latest->hasMorePages())
                        <a href="{{ $latest->nextPageUrl() }}#pesanan-terbaru" class="customer-btn small" rel="next">Berikutnya</a>
                    @endif
                </nav>
            </div>
        @endif
    </section>

@endsection
