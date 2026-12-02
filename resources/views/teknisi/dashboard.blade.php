@extends('teknisi.layout', ['navSection' => 'dashboard'])

@section('title', 'Dashboard Teknisi')
@section('heading', 'Dashboard')

@section('content')

    <section class="customers-heading">
        <p class="eyebrow">RINGKASAN AKUN TEKNISI</p>
        <h2>Pekerjaan akun ini</h2>
        <p class="customers-description">
            Angka dihitung langsung dari penugasan di cabang ini. Akun Teknisi dipakai bersama,
            jadi semua yang login dengan akun ini melihat data yang sama.
        </p>
    </section>

    {{-- FR-TEK-DSH-02 (4 kartu utama) + FR-TEK-DSH-05/06 (status diagnosis), satu baris. --}}
    <section class="customer-stats stats-row" aria-label="Ringkasan penugasan">
        <article class="customer-stat-card">
            <span class="stat-label">ANTREAN HARI INI</span>
            <strong data-count="active">{{ $counts['active'] }}</strong>
            <span><span data-count="high">{{ $counts['high'] }}</span> prioritas tinggi</span>
        </article>
        <article class="customer-stat-card">
            <span class="stat-label">PERLU DIAGNOSIS</span>
            <strong data-count="need_diagnosis">{{ $counts['need_diagnosis'] }}</strong>
            <span>belum dikirim ke Admin</span>
        </article>
        <article class="customer-stat-card">
            <span class="stat-label">SEDANG DIKERJAKAN</span>
            <strong data-count="in_repair">{{ $counts['in_repair'] }}</strong>
            <span>dalam perbaikan</span>
        </article>
        <article class="customer-stat-card">
            <span class="stat-label">SELESAI MINGGU INI</span>
            <strong data-count="finished">{{ $counts['finished'] }}</strong>
            <span>perbaikan teknis selesai</span>
        </article>
        <article class="customer-stat-card">
            <span class="stat-label">MENUNGGU REVIEW ADMIN</span>
            <strong data-count="awaiting_review">{{ $counts['awaiting_review'] }}</strong>
            <span>diagnosis sudah dikirim</span>
        </article>
        <article class="customer-stat-card">
            <span class="stat-label">DIAGNOSIS PERLU REVISI</span>
            <strong data-count="needs_revision">{{ $counts['needs_revision'] }}</strong>
            <span>dikembalikan Admin</span>
        </article>
    </section>

    {{-- FR-TEK-DSH-07: grafik batang satu seri, tooltip lewat title, tabel nilai untuk pembaca layar. --}}
    @php($peak = max(1, max(array_column($weekly, 'count'))))
    <section class="customers-card" style="padding:16px" aria-labelledby="weekly-title">
        <p class="field-label" id="weekly-title">DIAGNOSIS DIKIRIM MINGGU INI ({{ array_sum(array_column($weekly, 'count')) }})</p>
        <div class="weekly-chart" aria-hidden="true">
            @foreach ($weekly as $day)
                <div class="weekly-chart-col" title="{{ $day['label'] }} {{ \Carbon\Carbon::parse($day['date'])->locale('id')->translatedFormat('j M') }}: {{ $day['count'] }} diagnosis">
                    <span class="weekly-chart-value">{{ $day['count'] ?: '' }}</span>
                    <span class="weekly-chart-bar" style="height: {{ $day['count'] > 0 ? max(4, round($day['count'] / $peak * 100)) : 0 }}%"></span>
                    <span class="weekly-chart-label">{{ $day['label'] }}</span>
                </div>
            @endforeach
        </div>
        <table class="sr-only" data-weekly>
            <caption>Diagnosis dikirim per hari</caption>
            <tr>@foreach ($weekly as $day)<th scope="col">{{ $day['label'] }}</th>@endforeach</tr>
            <tr>@foreach ($weekly as $day)<td data-day="{{ $day['date'] }}">{{ $day['count'] }}</td>@endforeach</tr>
        </table>
    </section>

    <section class="customers-card">
        <div class="customers-heading customers-heading-row" style="padding: 16px">
            <p class="field-label">ANTREAN TERATAS</p>
            <a href="{{ route('teknisi.antrean') }}" class="customer-btn ghost small">Lihat semua</a>
        </div>

        @if ($preview->isEmpty())
            <div class="customers-empty"><p>Belum ada pesanan yang ditugaskan ke akun ini.</p></div>
        @else
            @include('teknisi.partials.queue-table', ['orders' => $preview])
        @endif
    </section>

@endsection
