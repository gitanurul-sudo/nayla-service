{{-- Laporan tahunan: tahun dipilih vs tahun sebelumnya, per bulan (§16.13, §16.16 #16; Slice 8B). --}}
@extends('admin.pesanan.layout')

@php
    $rp = fn (int $v) => ($v < 0 ? '−' : '').'Rp '.number_format(abs($v), 0, ',', '.');
    $year = $report['year'];
    $pct = fn (int $now, int $before) => $before === 0 ? ($now === 0 ? '—' : 'baru') : (($now >= $before ? '+' : '').round(($now - $before) / abs($before) * 100).'%');
    $metrics = ['cash' => 'Kas bersih', 'revenue' => 'Harga servis', 'profit' => 'Laba kotor', 'completed' => 'Pesanan selesai'];
    $fmt = fn (string $key, int $v) => $key === 'completed' ? (string) $v : $rp($v);
@endphp

@section('title', 'Laporan Tahunan')
@section('heading', 'Laporan')

@section('content')

    <section class="detail-head">
        <div>
            <a href="{{ route('admin.laporan') }}" class="customer-back">← Laporan</a>
            <div class="detail-title"><h2>{{ $year }} vs {{ $year - 1 }}</h2></div>
            <p>Laporan tahunan cabang ini</p>
        </div>
        <div class="report-actions detail-actions">
            <nav class="period-tabs" aria-label="Pilih tahun">
                @foreach (range($thisYear, max(2000, $thisYear - 4)) as $option)
                    <a href="{{ route('admin.laporan.tahunan', ['tahun' => $option]) }}" @class(['period-tab', 'is-active' => $option === $year])>{{ $option }}</a>
                @endforeach
            </nav>
            <a href="{{ route('admin.laporan.ekspor', ['periode' => 'rentang', 'dari' => $year.'-01-01', 'sampai' => $year.'-12-31']) }}" class="customer-btn">
                <i data-lucide="download"></i><span>CSV {{ $year }}</span>
            </a>
        </div>
    </section>

    @if ($report['ytd'])
        <div class="section-caption">
            <span>S/D BULAN INI</span>
            <span class="section-caption-meta">Januari–{{ $report['months'][$report['ytd']['months'] - 1]['label'] }}, dibanding bulan yang sama {{ $year - 1 }}</span>
        </div>
        <section class="customer-stats stats-row dash-stats" aria-label="Perbandingan sampai bulan ini">
            @foreach ($metrics as $key => $label)
                <article @class(['customer-stat-card', 'is-highlight' => $key === 'profit'])>
                    <span class="stat-label">{{ mb_strtoupper($label) }}</span>
                    <strong data-ytd="{{ $key }}">{{ $fmt($key, $report['ytd']['current'][$key]) }}</strong>
                    <span>{{ $year - 1 }}: {{ $fmt($key, $report['ytd']['previous'][$key]) }} · {{ $pct($report['ytd']['current'][$key], $report['ytd']['previous'][$key]) }}</span>
                </article>
            @endforeach
        </section>
    @endif

    <section class="customers-card">
        <div class="table-toolbar">
            <p class="table-toolbar-title">Per bulan</p>
            <span class="section-caption-meta">kas per tanggal bayar · laba per tanggal Selesai</span>
        </div>
        <div class="history-table-wrap" style="padding: 0 16px; overflow-x:auto">
            <table class="history-table annual-table">
                <thead>
                    <tr>
                        <th scope="col" rowspan="2">Bulan</th>
                        @foreach ($metrics as $label)
                            <th scope="colgroup" colspan="2" class="num">{{ $label }}</th>
                        @endforeach
                    </tr>
                    <tr>
                        @foreach ($metrics as $label)
                            <th scope="col" class="num">{{ $year }}</th>
                            <th scope="col" class="num muted">{{ $year - 1 }}</th>
                        @endforeach
                    </tr>
                </thead>
                <tbody>
                    @foreach ($report['months'] as $i => $month)
                        <tr data-month="{{ $i + 1 }}">
                            <th scope="row">{{ $month['label'] }}</th>
                            @foreach ($metrics as $key => $label)
                                <td class="num" data-current="{{ $key }}">{{ $fmt($key, $month['current'][$key]) }}</td>
                                <td class="num muted" data-previous="{{ $key }}">{{ $fmt($key, $month['previous'][$key]) }}</td>
                            @endforeach
                        </tr>
                    @endforeach
                </tbody>
                <tfoot>
                    <tr>
                        <th scope="row">Total setahun</th>
                        @foreach ($metrics as $key => $label)
                            <td class="num" data-total-current="{{ $key }}">{{ $fmt($key, $report['totals']['current'][$key]) }}</td>
                            <td class="num muted">{{ $fmt($key, $report['totals']['previous'][$key]) }}</td>
                        @endforeach
                    </tr>
                </tfoot>
            </table>
        </div>
    </section>

@endsection
