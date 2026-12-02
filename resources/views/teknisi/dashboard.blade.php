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

    <section class="customer-stats" aria-label="Ringkasan penugasan">
        <article class="customer-stat-card">
            <span class="stat-label">ANTREAN AKTIF</span>
            <strong data-count="active">{{ $counts['active'] }}</strong>
        </article>
        <article class="customer-stat-card">
            <span class="stat-label">PRIORITAS TINGGI</span>
            <strong data-count="high">{{ $counts['high'] }}</strong>
        </article>
        <article class="customer-stat-card">
            <span class="stat-label">SELESAI MINGGU INI</span>
            <strong data-count="finished">{{ $counts['finished'] }}</strong>
        </article>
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
