{{-- Dashboard Admin dari database, hanya cabang login (Slice 8A). Menggantikan halaman dummy. --}}
@extends('admin.pesanan.layout')

@php
    use App\Modules\Orders\Enums\ServiceStatus;
    use App\Modules\Payments\Models\Payment;
    use App\Modules\Reports\Support\ReportPeriod;

    $tz = config('orders.number_timezone');
    // Pencarian tabel ikut dibawa saat ganti periode, dan sebaliknya (FR-ADM-DSH-06).
    $tableQuery = array_filter(['q' => $keyword, 'status' => $status?->value]);
@endphp

@section('title', 'Dashboard')
@section('heading', 'Dashboard')

@section('content')

    <section class="customers-heading customers-heading-row">
        <div>
            <p class="eyebrow">RINGKASAN CABANG INI</p>
            <h2>Dashboard</h2>
        </div>
        <a href="{{ route('admin.pesanan.create') }}" class="customer-btn primary">
            <i data-lucide="plus"></i>
            <span>Tambah pesanan</span>
        </a>
    </section>

    {{-- Filter periode: tab preset + rentang manual dalam satu bar. --}}
    <section class="period-bar" aria-label="Filter periode">
        <nav class="period-tabs" aria-label="Pilih periode">
            @foreach (ReportPeriod::PRESETS as $key => $label)
                @continue($key === 'rentang')
                <a href="{{ route('admin.dashboard', ['periode' => $key] + $tableQuery) }}"
                   @class(['period-tab', 'is-active' => $period->preset === $key])
                   @if ($period->preset === $key) aria-current="true" @endif>{{ $label }}</a>
            @endforeach
        </nav>

        <form method="GET" action="{{ route('admin.dashboard') }}" @class(['period-range', 'is-active' => $period->preset === 'rentang'])>
            <input type="hidden" name="periode" value="rentang">
            @foreach ($tableQuery as $name => $value)
                <input type="hidden" name="{{ $name }}" value="{{ $value }}">
            @endforeach
            <i data-lucide="calendar-range" class="period-range-icon" aria-hidden="true"></i>
            <label class="sr-only" for="dari">Dari tanggal</label>
            <input type="date" id="dari" name="dari" value="{{ $period->from->toDateString() }}" required>
            <span class="period-range-sep" aria-hidden="true">–</span>
            <label class="sr-only" for="sampai">Sampai tanggal</label>
            <input type="date" id="sampai" name="sampai" value="{{ $period->to->toDateString() }}" required>
            <button type="submit" class="period-apply">Terapkan</button>
        </form>
    </section>

    <div class="section-caption">
        <span>STATUS PESANAN</span>
        <span class="section-caption-meta" data-period-label>{{ $period->label() }}</span>
    </div>
    <section class="customer-stats stats-row dash-stats" aria-label="Kartu status pesanan">
        <article class="customer-stat-card">
            <span class="stat-label">PESANAN MASUK</span>
            <strong data-card="received">{{ $cards['received'] }}</strong>
            <span>diterima</span>
        </article>
        <article class="customer-stat-card">
            <span class="stat-label">SELESAI</span>
            <strong data-card="completed">{{ $cards['completed'] }}</strong>
            <span>lunas &amp; diserahkan</span>
        </article>
        @foreach ($cards['snapshot'] as $key => $count)
            <article class="customer-stat-card">
                <span class="stat-label">{{ mb_strtoupper(ServiceStatus::from($key)->label()) }}</span>
                <strong data-card="{{ $key }}">{{ $count }}</strong>
                <span>posisi akhir periode</span>
            </article>
        @endforeach
    </section>

    <div class="section-caption"><span>PEMASUKAN KAS</span><span class="section-caption-meta">per tanggal bayar</span></div>
    <section class="customer-stats dash-stats" aria-label="Pemasukan kas">
        <article class="customer-stat-card">
            <span class="stat-label">BRUTO</span>
            <strong data-cash="gross">{{ Payment::rupiah($cash['gross']) }}</strong>
            <span>{{ $cash['count'] }} pembayaran, termasuk DP</span>
        </article>
        <article class="customer-stat-card">
            <span class="stat-label">REFUND</span>
            <strong data-cash="refund">{{ Payment::rupiah($cash['refund']) }}</strong>
            <span>dikembalikan ke pelanggan</span>
        </article>
        <article class="customer-stat-card is-highlight">
            <span class="stat-label">BERSIH</span>
            <strong data-cash="net">{{ $cash['net'] < 0 ? '−' : '' }}{{ Payment::rupiah(abs($cash['net'])) }}</strong>
            <span>bruto − refund</span>
        </article>
    </section>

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
                            <th scope="col">Biaya</th>
                            <th scope="col">Pembayaran</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($latest as $order)
                            @php($bill = $billing[$order->id])
                            <tr data-latest-order="{{ $order->order_number }}">
                                <td><a href="{{ route('admin.pesanan.show', $order) }}">{{ $order->order_number }}</a></td>
                                <td>{{ $order->created_at->copy()->setTimezone($tz)->locale('id')->translatedFormat('j M Y, H:i') }}</td>
                                <td>{{ $order->customer->name }}<br><small>{{ $order->customer->displayPhone() }}</small></td>
                                <td>{{ $order->device_brand }} {{ $order->device_model }}</td>
                                <td>{{ $order->service_status->label() }}</td>
                                <td data-total>{{ $bill['total'] === null ? 'Belum Ditentukan' : Payment::rupiah($bill['total']) }}</td>
                                <td>{{ $bill['status']->label() }}</td>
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
