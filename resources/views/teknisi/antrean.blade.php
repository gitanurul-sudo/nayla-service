@extends('teknisi.layout', ['navSection' => 'antrean'])

@php
    use App\Modules\Orders\Enums\ServiceStatus;

    // Tahap kerja (CR-UJI-17): filter di halaman, antrean kecil jadi tidak perlu query ulang.
    $stages = [
        'semua' => ['Semua', null],
        'diagnosis' => ['Perlu diagnosis', [ServiceStatus::BaruDicatat, ServiceStatus::DalamPemeriksaan]],
        'perbaikan' => ['Perbaikan', [ServiceStatus::DalamPerbaikan]],
        'tunggu' => ['Tunggu persetujuan', [ServiceStatus::MenungguPersetujuan]],
        // CR-UJI-20: sudah selesai dikerjakan akun ini, menunggu pelanggan (bukan bagian antrean kerja).
        'siap' => ['Siap diambil', 'ready'],
    ];
    $stage = array_key_exists(request('tahap'), $stages) ? request('tahap') : 'semua';
    $inStage = fn (string $key) => match (true) {
        $stages[$key][1] === null => $orders,
        $stages[$key][1] === 'ready' => $ready,
        default => $orders->filter(fn ($o) => in_array($o->service_status, $stages[$key][1], true)),
    };
    $shown = $inStage($stage)->values();
@endphp

@section('title', 'Antrean')
@section('heading', 'Antrean')

@section('content')

    <section class="page-head">
        <p><strong>{{ $orders->count() }}</strong> pesanan ditugaskan ke akun ini{{ $period->isAll() ? '' : ' · diterima '.$period->phrase() }}</p>
    </section>

    @include('partials.date-filter-bar', ['period' => $period, 'route' => 'teknisi.antrean', 'carry' => $stage === 'semua' ? [] : ['tahap' => $stage]])

    <nav class="status-chips" aria-label="Tahap kerja">
        @foreach ($stages as $key => [$label])
            <a href="{{ route('teknisi.antrean', ($key === 'semua' ? [] : ['tahap' => $key]) + $period->query()) }}"
               @class(['status-chip', 'tone-success' => $key === 'siap', 'is-active' => $stage === $key]) data-stage="{{ $key }}"
               @if ($stage === $key) aria-current="true" @endif>@if ($key === 'siap')<span class="chip-dot" aria-hidden="true"></span>@endif{{ $label }} <span class="chip-count">{{ $inStage($key)->count() }}</span></a>
        @endforeach
    </nav>

    <section class="customers-card">
        <div class="order-sort">
            @if ($stage === 'siap')
                <p class="order-sort-hint"><i data-lucide="package-check" aria-hidden="true"></i>
                    HP yang sudah selesai dikerjakan akun ini dan <strong>menunggu diambil pelanggan</strong>. Tidak perlu dikerjakan lagi.</p>
            @else
                <p class="order-sort-hint"><i data-lucide="list-ordered" aria-hidden="true"></i>
                    Kerjakan dari nomor 1: <strong>Prioritas Tinggi</strong> → <strong>pelanggan ditunggu</strong> → <strong>paling lama masuk</strong>. Yang menunggu persetujuan pelanggan ada di bawah, jangan dikerjakan dulu.</p>
            @endif
        </div>

        @if ($shown->isEmpty())
            <div class="customers-empty"><p>{{ $stage === 'siap' ? 'Tidak ada HP yang menunggu diambil.' : ($orders->isEmpty() ? ($period->isAll() ? 'Belum ada pesanan yang ditugaskan ke akun ini.' : 'Tidak ada pesanan yang diterima '.$period->phrase().'.') : 'Tidak ada pesanan di tahap ini.') }}</p></div>
        @else
            @include('teknisi.partials.queue-table', ['orders' => $shown, 'numbered' => $stage !== 'siap'])
        @endif
    </section>

@endsection
