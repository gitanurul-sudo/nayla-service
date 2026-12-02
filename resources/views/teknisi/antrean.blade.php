@extends('teknisi.layout', ['navSection' => 'antrean'])

@section('title', 'Antrean')
@section('heading', 'Antrean')

@section('content')

    <section class="customers-heading">
        <p class="eyebrow">PENUGASAN AKTIF</p>
        <h2>Antrean akun Teknisi</h2>
        <p class="customers-description">
            Pesanan yang sedang ditugaskan ke akun ini di cabang ini. Prioritas Tinggi tampil lebih dulu,
            lalu yang paling lama diterima.
        </p>
    </section>

    <section class="customers-card">
        @if ($orders->isEmpty())
            <div class="customers-empty"><p>Belum ada pesanan yang ditugaskan ke akun ini.</p></div>
        @else
            @include('teknisi.partials.queue-table', ['orders' => $orders])
        @endif

        <div class="customers-footer">
            <span>{{ $orders->count() }} pesanan aktif</span>
        </div>
    </section>

@endsection
