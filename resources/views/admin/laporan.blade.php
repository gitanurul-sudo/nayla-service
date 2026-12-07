{{-- Laporan keuangan & inventori dari database, cabang login (Slice 8B). Menggantikan halaman dummy. --}}
@extends('admin.pesanan.layout')

@php
    use App\Modules\Reports\Queries\FinanceReport;

    $tz = config('orders.number_timezone');
    $rp = fn (int $v) => ($v < 0 ? '−' : '').'Rp '.number_format(abs($v), 0, ',', '.');
    // Perbandingan dengan periode sebelumnya yang sama panjang (FR-ADM-REP-05).
    $delta = function (int $now, int $before) {
        if ($before === 0) {
            return $now === 0 ? ['flat', 'sama'] : ['up', 'baru'];
        }
        $pct = (int) round(($now - $before) / abs($before) * 100);

        return [$pct > 0 ? 'up' : ($pct < 0 ? 'down' : 'flat'), ($pct > 0 ? '+' : '').$pct.'%'];
    };
    $carry = array_filter(['skala' => request('skala'), 'grafik' => $metric === 'profit' ? 'laba' : null]);
    $periodQuery = $period->query();
    $values = array_column($series, $metric);
    $maxPos = max(0, ...$values);
    $maxNeg = abs(min(0, ...$values));
    $span = max(1, $maxPos + $maxNeg);
    $posShare = $maxNeg === 0 ? 100 : round($maxPos / $span * 100, 2);
@endphp

@section('title', 'Laporan')
@section('heading', 'Laporan')

@section('content')

    <section class="customers-heading customers-heading-row">
        <div>
            <p class="eyebrow">LAPORAN CABANG INI</p>
            <h2>Laporan</h2>
        </div>
        <div class="report-actions">
            <a href="{{ route('admin.laporan.tahunan') }}" class="customer-btn">
                <i data-lucide="calendar-days"></i><span>Tahunan</span>
            </a>
            <a href="{{ route('admin.laporan.cetak', $periodQuery) }}" class="customer-btn" target="_blank" rel="noopener">
                <i data-lucide="printer"></i><span>Cetak / PDF</span>
            </a>
            <a href="{{ route('admin.laporan.ekspor', $periodQuery) }}" class="customer-btn primary">
                <i data-lucide="download"></i><span>CSV Laba Kotor</span>
            </a>
            <a href="{{ route('admin.laporan.ekspor', ['jenis' => 'kas'] + $periodQuery) }}" class="customer-btn">
                <i data-lucide="download"></i><span>CSV Kas</span>
            </a>
        </div>
    </section>

    @include('reports.period-bar', ['route' => 'admin.laporan', 'carry' => $carry])

    <div class="section-caption">
        <span>PEMASUKAN KAS</span>
        <span class="section-caption-meta" data-period-label>{{ $period->label() }} · dibanding {{ $period->previous()->label() }}</span>
    </div>
    <section class="customer-stats dash-stats" aria-label="Pemasukan kas">
        @foreach (['gross' => ['BRUTO', 'termasuk DP'], 'refund' => ['REFUND', 'dikembalikan'], 'net' => ['BERSIH', 'bruto − refund']] as $key => [$label, $hint])
            @php([$dir, $text] = $delta($summary['cash'][$key], $previous['cash'][$key]))
            <article @class(['customer-stat-card', 'is-highlight' => $key === 'net'])>
                <span class="stat-label">{{ $label }}</span>
                <strong data-cash="{{ $key }}">{{ $rp($summary['cash'][$key]) }}</strong>
                <span>{{ $hint }} · <span class="delta delta-{{ $dir }}">{{ $text }}</span></span>
            </article>
        @endforeach
    </section>

    <div class="section-caption">
        <span>LABA KOTOR</span>
        <span class="section-caption-meta">pesanan Selesai dalam periode · tanpa gaji &amp; operasional</span>
    </div>
    <section class="customer-stats stats-row dash-stats" aria-label="Laba kotor">
        @php([$dir, $text] = $delta($summary['completed'], $previous['completed']))
        <article class="customer-stat-card">
            <span class="stat-label">PESANAN SELESAI</span>
            <strong data-profit="completed">{{ $summary['completed'] }}</strong>
            <span><span class="delta delta-{{ $dir }}">{{ $text }}</span></span>
        </article>
        <article class="customer-stat-card">
            <span class="stat-label">HARGA SERVIS</span>
            <strong data-profit="revenue">{{ $rp($summary['revenue']) }}</strong>
            <span>harga final disetujui</span>
        </article>
        <article class="customer-stat-card">
            <span class="stat-label">MODAL SPAREPART</span>
            <strong data-profit="cost">{{ $rp($summary['cost']) }}</strong>
            <span>snapshot modal terpakai</span>
        </article>
        @php([$dir, $text] = $delta($summary['profit'], $previous['profit']))
        <article class="customer-stat-card is-highlight">
            <span class="stat-label">LABA KOTOR</span>
            <strong data-profit="profit">{{ $rp($summary['profit']) }}</strong>
            <span>harga − modal · <span class="delta delta-{{ $dir }}">{{ $text }}</span></span>
        </article>
    </section>
    @if ($summary['cost_unknown'] > 0)
        <p class="report-note" role="note" data-cost-unknown>{{ $summary['cost_unknown'] }} pesanan memakai sparepart tanpa harga modal (stok awal tanpa harga beli); modalnya dihitung Rp 0.</p>
    @endif

    {{-- Grafik satu seri, satu sumbu; tooltip lewat title; tabel nilai untuk pembaca layar (FR-ADM-REP-05). --}}
    <section class="customers-card report-chart-card" aria-labelledby="chart-title">
        <div class="table-toolbar">
            <p class="table-toolbar-title" id="chart-title">{{ $metric === 'profit' ? 'Laba kotor' : 'Kas bersih' }} per {{ ['harian' => 'hari', 'mingguan' => 'minggu', 'bulanan' => 'bulan'][$scale] }}</p>
            <div class="table-toolbar-form">
                <nav class="period-tabs" aria-label="Data grafik">
                    <a href="{{ route('admin.laporan', $periodQuery + array_filter(['skala' => request('skala')])) }}" @class(['period-tab', 'is-active' => $metric === 'cash'])>Kas bersih</a>
                    <a href="{{ route('admin.laporan', $periodQuery + array_filter(['skala' => request('skala'), 'grafik' => 'laba'])) }}" @class(['period-tab', 'is-active' => $metric === 'profit'])>Laba kotor</a>
                </nav>
                <nav class="period-tabs" aria-label="Skala grafik">
                    @foreach (FinanceReport::SCALES as $key => $label)
                        <a href="{{ route('admin.laporan', $periodQuery + ['skala' => $key] + array_filter(['grafik' => $metric === 'profit' ? 'laba' : null])) }}"
                           @class(['period-tab', 'is-active' => $scale === $key])>{{ $label }}</a>
                    @endforeach
                </nav>
            </div>
        </div>

        <div class="report-chart" aria-hidden="true" style="--cols: {{ count($series) }}">
            @foreach ($series as $bar)
                @php($v = $bar[$metric])
                <div class="report-chart-col" title="{{ $bar['label'] }}: {{ $rp($v) }}">
                    <div class="report-chart-pos" style="flex-basis: {{ $posShare }}%">
                        @if ($v > 0)<span class="report-chart-bar" style="height: {{ max(2, round($v / max(1, $maxPos) * 100)) }}%"></span>@endif
                    </div>
                    <div class="report-chart-neg" style="flex-basis: {{ 100 - $posShare }}%">
                        @if ($v < 0)<span class="report-chart-bar is-negative" style="height: {{ max(2, round(abs($v) / max(1, $maxNeg) * 100)) }}%"></span>@endif
                    </div>
                </div>
            @endforeach
        </div>
        <div class="report-chart-axis" aria-hidden="true" style="--cols: {{ count($series) }}">
            @foreach ($series as $i => $bar)
                <span>{{ count($series) <= 16 || $i % (int) ceil(count($series) / 12) === 0 ? $bar['label'] : '' }}</span>
            @endforeach
        </div>
        <p class="report-chart-legend">Puncak {{ $rp($maxPos) }}@if ($maxNeg > 0) · terendah {{ $rp(-$maxNeg) }} (batang merah = minus)@endif</p>
        <table class="sr-only" data-series>
            <caption>{{ $metric === 'profit' ? 'Laba kotor' : 'Kas bersih' }} per periode</caption>
            <tr><th scope="col">Periode</th><th scope="col">Nilai</th></tr>
            @foreach ($series as $bar)
                <tr><td>{{ $bar['label'] }}</td><td data-bucket="{{ $bar['key'] }}">{{ $bar[$metric] }}</td></tr>
            @endforeach
        </table>
    </section>

    @include('reports.category-breakdown', ['byCategory' => $byCategory])

    <section class="customers-card" id="transaksi">
        <div class="table-toolbar">
            <p class="table-toolbar-title">Transaksi Berhasil</p>
            <span class="section-caption-meta">pesanan lunas &amp; diserahkan ({{ $transactions->total() }})</span>
        </div>

        @if ($transactions->isEmpty())
            <div class="customers-empty"><p>Belum ada pesanan selesai pada periode ini.</p></div>
        @else
            <div class="history-table-wrap" style="padding: 0 16px">
                <table class="history-table">
                    <thead>
                        <tr>
                            <th scope="col">Selesai</th>
                            <th scope="col">Nomor Nota</th>
                            <th scope="col">Pelanggan</th>
                            <th scope="col">Perangkat</th>
                            <th scope="col" class="num">Harga Servis</th>
                            <th scope="col" class="num">Modal</th>
                            <th scope="col" class="num">Laba Kotor</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($transactions as $row)
                            <tr data-transaction="{{ $row['order']->order_number }}">
                                <td>{{ $row['completed_at']->setTimezone($tz)->locale('id')->translatedFormat('j M Y, H:i') }}</td>
                                <td>
                                    <a href="{{ route('admin.pesanan.show', $row['order']->id) }}">{{ $row['order']->order_number }}</a>
                                    @if ($row['order']->warranty_of_order_id)<br><small class="badge-soft">GARANSI</small>@endif
                                </td>
                                <td>{{ $row['order']->customer?->name }}</td>
                                <td>{{ $row['order']->device_brand }} {{ $row['order']->device_model }}</td>
                                <td class="num">{{ $rp($row['revenue']) }}</td>
                                <td class="num">{{ $rp($row['cost']) }}@if ($row['cost_unknown']) <span title="Ada sparepart tanpa harga modal">*</span>@endif</td>
                                <td class="num" data-profit-cell>{{ $rp($row['profit']) }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif

        @if ($transactions->hasPages())
            <div class="customers-footer">
                <span>Halaman {{ $transactions->currentPage() }} dari {{ $transactions->lastPage() }}</span>
                <nav class="customer-pagination" aria-label="Navigasi transaksi">
                    @if (! $transactions->onFirstPage())
                        <a href="{{ $transactions->previousPageUrl() }}" class="customer-btn small" rel="prev">Sebelumnya</a>
                    @endif
                    @if ($transactions->hasMorePages())
                        <a href="{{ $transactions->nextPageUrl() }}" class="customer-btn small" rel="next">Berikutnya</a>
                    @endif
                </nav>
            </div>
        @endif
    </section>

    <div class="section-caption" style="margin-top:24px">
        <span>INVENTORI</span>
        <span class="section-caption-meta">stok terkini, tidak ikut filter tanggal</span>
    </div>
    <section class="customer-stats stats-row dash-stats" aria-label="Ringkasan inventori">
        <article class="customer-stat-card">
            <span class="stat-label">SPAREPART AKTIF</span>
            <strong data-inventory="items">{{ $inventory['items'] }}</strong>
        </article>
        <article class="customer-stat-card">
            <span class="stat-label">MENIPIS</span>
            <strong data-inventory="low">{{ $inventory['low'] }}</strong>
            <span>≤ stok minimum</span>
        </article>
        <article class="customer-stat-card">
            <span class="stat-label">HABIS</span>
            <strong data-inventory="out">{{ $inventory['out'] }}</strong>
        </article>
        <article class="customer-stat-card">
            <span class="stat-label">STOK RUSAK</span>
            <strong data-inventory="damaged">{{ $inventory['damaged'] }}</strong>
            <span>unit, terpisah dari tersedia</span>
        </article>
        <article class="customer-stat-card">
            <span class="stat-label">NILAI STOK</span>
            <strong data-inventory="value">{{ $rp($inventory['value']) }}</strong>
            <span>tersedia × modal terakhir</span>
        </article>
    </section>

    <section class="customers-card">
        <div class="table-toolbar">
            <p class="table-toolbar-title">Perlu Dibeli</p>
            <div class="table-toolbar-form">
                <a href="{{ route('admin.sparepart', ['menipis' => 1]) }}" class="period-apply" style="display:inline-flex;align-items:center;text-decoration:none">Lihat katalog</a>
                <a href="{{ route('admin.laporan.ekspor-inventori') }}" class="period-apply" style="display:inline-flex;align-items:center;text-decoration:none">CSV Inventori</a>
            </div>
        </div>
        @if ($lowStock->isEmpty())
            <div class="customers-empty"><p>Semua stok di atas batas minimum.</p></div>
        @else
            <div class="history-table-wrap" style="padding: 0 16px">
                <table class="history-table">
                    <thead><tr><th scope="col">Sparepart</th><th scope="col">Kategori</th><th scope="col" class="num">Tersedia</th><th scope="col" class="num">Minimum</th></tr></thead>
                    <tbody>
                        @foreach ($lowStock as $part)
                            <tr data-low-stock>
                                <td>{{ $part['name'] }}</td>
                                <td>{{ $part['category'] ?? '—' }}</td>
                                <td class="num">{{ $part['available'] === 0 ? 'Habis' : $part['available'] }}</td>
                                <td class="num">{{ $part['min_stock'] }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    </section>

@endsection
