@extends('teknisi.layout', ['navSection' => 'dashboard'])

@section('title', 'Dashboard Teknisi')
@section('heading', 'Dashboard')

@section('content')

    <section class="page-head">
        <p>Ringkasan pekerjaan akun Teknisi <strong>{{ auth()->user()->branch?->name ?? 'cabang ini' }}</strong></p>
        <a href="{{ route('teknisi.antrean') }}" class="customer-btn primary">
            <i data-lucide="list-checks"></i>
            <span>Buka antrean</span>
        </a>
    </section>

    {{-- CR-UJI-18: tanggal hanya untuk Selesai & grafik; kartu antrean = keadaan sekarang. --}}
    @include('partials.date-filter-bar', ['period' => $period, 'route' => 'teknisi.dashboard', 'presets' => $presets, 'default' => '7_hari'])

    {{-- FR-TEK-DSH-02 (4 kartu utama), bisa diklik ke antrean per tahap (CR-UJI-17). --}}
    <section class="customer-stats stats-row dash-stats" aria-label="Ringkasan penugasan">
        <a href="{{ route('teknisi.antrean') }}" class="customer-stat-card is-link">
            <div class="stat-head"><span class="stat-label">ANTREAN</span><span class="stat-glyph tone-accent"><i data-lucide="list-checks"></i></span></div>
            <strong data-count="active">{{ $counts['active'] }}</strong>
            <span><span data-count="high">{{ $counts['high'] }}</span> prioritas tinggi</span>
        </a>
        <a href="{{ route('teknisi.antrean', ['tahap' => 'diagnosis']) }}" class="customer-stat-card is-link">
            <div class="stat-head"><span class="stat-label">PERLU DIAGNOSIS</span><span class="stat-glyph tone-info"><i data-lucide="search"></i></span></div>
            <strong data-count="need_diagnosis">{{ $counts['need_diagnosis'] }}</strong>
            <span>belum dikirim ke Admin</span>
        </a>
        <a href="{{ route('teknisi.antrean', ['tahap' => 'perbaikan']) }}" class="customer-stat-card is-link">
            <div class="stat-head"><span class="stat-label">SEDANG DIKERJAKAN</span><span class="stat-glyph tone-purple"><i data-lucide="wrench"></i></span></div>
            <strong data-count="in_repair">{{ $counts['in_repair'] }}</strong>
            <span>dalam perbaikan</span>
        </a>
        <a href="{{ route('teknisi.antrean', ['tahap' => 'siap']) }}" class="customer-stat-card is-link" data-ready-card>
            <div class="stat-head"><span class="stat-label">SIAP DIAMBIL</span><span class="stat-glyph tone-warning"><i data-lucide="package-check"></i></span></div>
            <strong data-count="ready">{{ $ready['count'] }}</strong>
            @php($readyDays = $ready['oldest'] ? (int) $ready['oldest']->copy()->startOfDay()->diffInDays(now()->startOfDay()) : 0)
            <span @class(['is-late' => $readyDays >= 3])>{{ $ready['count'] ? ($readyDays >= 1 ? "terlama {$readyDays} hari di toko" : 'menunggu pelanggan ambil') : 'tidak ada HP menunggu' }}</span>
        </a>
        <a href="{{ route('teknisi.riwayat') }}" class="customer-stat-card is-link">
            <div class="stat-head"><span class="stat-label">SELESAI · {{ mb_strtoupper($period->phrase()) }}</span><span class="stat-glyph tone-success"><i data-lucide="circle-check"></i></span></div>
            <strong data-count="finished">{{ $counts['finished'] }}</strong>
            <span>perbaikan teknis selesai</span>
        </a>
    </section>

    {{-- FR-TEK-DSH-05/06: status diagnosis yang sudah dikirim. --}}
    <a href="{{ route('teknisi.diagnosis') }}" @class(['tech-diag-strip', 'has-revision' => $counts['needs_revision'] > 0])>
        <i data-lucide="stethoscope" aria-hidden="true"></i>
        <span>Diagnosis: <strong data-count="awaiting_review">{{ $counts['awaiting_review'] }}</strong> menunggu review Admin</span>
        <span class="tech-diag-sep" aria-hidden="true">·</span>
        <span><strong data-count="needs_revision">{{ $counts['needs_revision'] }}</strong> perlu revisi (dikembalikan Admin)</span>
        <span class="tech-diag-go">Buka →</span>
    </a>

    {{-- FR-TEK-DSH-07: grafik batang satu seri, tooltip lewat title, tabel nilai untuk pembaca layar. --}}
    @php($peak = max(1, max(array_column($weekly, 'count'))))
    <div class="section-caption"><span id="weekly-title">DIAGNOSIS DIKIRIM · {{ mb_strtoupper($period->phrase()) }}</span><span class="section-caption-meta">{{ array_sum(array_column($weekly, 'count')) }} diagnosis</span></div>
    <section class="customers-card tech-chart-card" aria-labelledby="weekly-title">
        @php($every = max(1, (int) ceil(count($weekly) / 10)))
        <div class="weekly-chart" aria-hidden="true" style="grid-template-columns: repeat({{ max(7, count($weekly)) }}, minmax(0, 1fr))">
            @foreach ($weekly as $day)
                <div class="weekly-chart-col" title="{{ $day['label'] }} {{ \Carbon\Carbon::parse($day['date'])->locale('id')->translatedFormat('j M') }}: {{ $day['count'] }} diagnosis">
                    <span class="weekly-chart-value">{{ $day['count'] ?: '' }}</span>
                    <span class="weekly-chart-bar" style="height: {{ $day['count'] > 0 ? max(4, round($day['count'] / $peak * 100)) : 0 }}%"></span>
                    @if ($loop->index % $every === 0)<span class="weekly-chart-label">{{ $day['label'] }}</span>@endif
                </div>
            @endforeach
        </div>
        <table class="sr-only" data-weekly>
            <caption>Diagnosis dikirim per {{ count($weekly) && $period->days() > 31 ? 'minggu' : 'hari' }}</caption>
            <tr>@foreach ($weekly as $day)<th scope="col">{{ $day['label'] }}</th>@endforeach</tr>
            <tr>@foreach ($weekly as $day)<td data-day="{{ $day['date'] }}">{{ $day['count'] }}</td>@endforeach</tr>
        </table>
    </section>

    <div class="section-caption"><span>ANTREAN TERATAS</span><a href="{{ route('teknisi.antrean') }}" class="section-caption-meta">Lihat semua →</a></div>
    <section class="customers-card">
        @if ($preview->isEmpty())
            <div class="customers-empty"><p>Belum ada pesanan yang ditugaskan ke akun ini.</p></div>
        @else
            @include('teknisi.partials.queue-table', ['orders' => $preview])
        @endif
    </section>

@endsection
