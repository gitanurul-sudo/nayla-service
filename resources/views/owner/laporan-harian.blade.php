{{-- Slice 12C: laporan harian semua toko untuk Owner. Angka = data terkini; kas = catatan tutup toko. --}}
@extends('owner.layout')

@php
    use App\Modules\Payments\Models\Payment;
    $rp = fn (int $v) => Payment::rupiah($v);
    $signed = fn (int $v) => ($v > 0 ? '+' : ($v < 0 ? '−' : '')).Payment::rupiah(abs($v));
    $state = [
        'ditutup' => ['is-success', 'Ditutup'],
        'tidak_ditutup' => ['is-danger', 'Tidak ditutup'],
        'belum' => ['is-muted', 'Belum ditutup'],
    ];
    $methods = ['tunai' => 'Tunai', 'transfer' => 'Transfer', 'qris' => 'QRIS'];
    $prev = $date->subDay();
    $next = $date->addDay();
    $totalIncome = $stores->sum(fn ($s) => $s['figures']['income_total'] - $s['figures']['refund_total']);
    $totalReceived = $stores->sum(fn ($s) => $s['figures']['received']);
    $totalCompleted = $stores->sum(fn ($s) => $s['figures']['completed']);
@endphp

@section('title', 'Laporan · Keuangan Harian')
@section('heading', 'Laporan')

@section('content')

    @include('owner._tabs', ['group' => 'laporan'])

    <header class="owner-head daily-head">
        <div>
            <p><strong>{{ $date->locale('id')->translatedFormat('l, j F Y') }}</strong> · Semua toko. Pesanan &amp; uang masuk dihitung dari data terkini, kas laci dari catatan Tutup Toko.</p>
        </div>
        <form method="GET" action="{{ route('owner.laporan-harian') }}" class="daily-nav">
            <a href="{{ route('owner.laporan-harian', ['tanggal' => $prev->toDateString()]) }}" class="customer-btn ghost" aria-label="Hari sebelumnya"><i data-lucide="chevron-left"></i></a>
            <input type="date" name="tanggal" value="{{ $date->toDateString() }}" max="{{ $today->toDateString() }}" aria-label="Pilih tanggal">
            <button type="submit" class="customer-btn ghost">Lihat</button>
            @if ($next->lte($today))
                <a href="{{ route('owner.laporan-harian', ['tanggal' => $next->toDateString()]) }}" class="customer-btn ghost" aria-label="Hari berikutnya"><i data-lucide="chevron-right"></i></a>
            @endif
        </form>
    </header>

    <dl class="daily-total">
        <div><dt><i data-lucide="smartphone"></i> Pesanan masuk</dt><dd>{{ $totalReceived }}</dd></div>
        <div><dt><i data-lucide="circle-check"></i> Selesai</dt><dd>{{ $totalCompleted }}</dd></div>
        <div class="is-primary"><dt><i data-lucide="wallet"></i> Uang masuk bersih</dt><dd>{{ $rp((int) $totalIncome) }}</dd></div>
        <div><dt><i data-lucide="store"></i> Toko ditutup</dt><dd>{{ $stores->where('state', 'ditutup')->count() }} / {{ $stores->count() }}</dd></div>
    </dl>

    <div class="branch-grid daily-grid">
        @foreach ($stores as $store)
            @php($f = $store['figures'])
            @php($latest = $store['latest'])
            <article class="branch-card daily-card" data-daily-store="{{ $store['branch']->code }}" data-state="{{ $store['state'] }}">
                <header class="bc-head">
                    <span class="branch-code">{{ $store['branch']->code }}</span>
                    <div class="bc-title">
                        <strong>{{ preg_replace('/^Nayla Service\s*[–-]\s*/u', '', $store['branch']->name) ?: $store['branch']->name }}</strong>
                        <span class="pill {{ $state[$store['state']][0] }}">{{ $state[$store['state']][1] }}</span>
                    </div>
                </header>

                @if ($latest?->isClosed())
                    <div @class(['daily-cash', 'is-off' => $latest->difference !== 0])>
                        <div><span>Uang hasil (laci − modal)</span><b>{{ $rp((int) $latest->countedCash()) }}</b></div>
                        <div><span>Seharusnya</span><b>{{ $rp($latest->expected_cash) }}</b></div>
                        <div><span>Selisih</span><b data-difference="{{ $latest->difference }}">{{ $latest->difference === 0 ? 'Cocok' : $signed((int) $latest->difference) }}</b></div>
                    </div>
                    <p class="daily-meta">Ditutup {{ $latest->closed_at->setTimezone('Asia/Jakarta')->format('H:i') }} oleh {{ $latest->closer?->name ?? '—' }} · modal kembalian {{ $rp((int) $latest->opening_float) }}@if ($store['versions']->count() > 1) · tutup ulang {{ $store['versions']->count() - 1 }}× @endif</p>
                    @if ($latest->note)
                        <p class="daily-note"><i data-lucide="message-square-text"></i> {{ $latest->note }}</p>
                    @endif
                    @if ($latest->reason)
                        <p class="daily-note"><i data-lucide="rotate-ccw"></i> Alasan tutup ulang: {{ $latest->reason }}</p>
                    @endif
                    @if ($store['late'] > 0)
                        <p class="daily-warn" data-late="{{ $store['late'] }}"><i data-lucide="triangle-alert"></i> {{ $store['late'] }} transaksi dicatat setelah toko ditutup.</p>
                    @endif
                @elseif ($store['state'] === 'tidak_ditutup')
                    <p class="daily-warn"><i data-lucide="triangle-alert"></i> Admin tidak menekan Tutup Toko — kas laci tidak dihitung. Tunai seharusnya {{ $rp($f['expected_cash']) }}.</p>
                @else
                    <p class="daily-meta">Belum ditutup. Tunai sejauh ini {{ $rp($f['expected_cash']) }}.</p>
                @endif

                <div class="daily-body">
                <dl class="bc-stats">
                    <div><dt>Masuk</dt><dd>{{ $f['received'] }}</dd></div>
                    <div><dt>Selesai</dt><dd>{{ $f['completed'] }}</dd></div>
                    <div><dt>Batal</dt><dd>{{ $f['cancelled'] }}</dd></div>
                    <div><dt>Sparepart</dt><dd>{{ $f['parts_used'] }}</dd></div>
                </dl>

                <table class="daily-table">
                    <tbody>
                        @foreach ($methods as $key => $label)
                            <tr><th scope="row">{{ $label }}</th><td>{{ $rp($f['payments'][$key]['in']) }}</td><td class="daily-refund">@if ($f['payments'][$key]['refund'] > 0) −{{ $rp($f['payments'][$key]['refund']) }} @endif</td></tr>
                        @endforeach
                        <tr><th scope="row">Modal sparepart</th><td>{{ $rp($f['parts_cost']) }}</td><td></td></tr>
                        <tr><th scope="row">Stok masuk ({{ $f['purchases'] }})</th><td>{{ $rp($f['purchase_total']) }}</td><td></td></tr>
                    </tbody>
                </table>
                </div>
            </article>
        @endforeach
    </div>

@endsection
