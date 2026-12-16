{{-- Ringkasan semua cabang untuk Owner (Slice 10A). Angka per cabang = query laporan Admin yang sama. --}}
@extends('owner.layout')

@php
    use App\Modules\Payments\Models\Payment;

    $rp = fn (int $value) => ($value < 0 ? '−' : '').Payment::rupiah(abs($value));
    $cashBase = max(0, $total['cash']);
@endphp

@section('title', 'Ringkasan Cabang')
@section('heading', 'Ringkasan Cabang')

@section('content')

    <header class="owner-head">
        <div>
            <p>Kinerja seluruh toko dalam satu layar. Angka tiap toko dihitung sama persis dengan laporan Admin toko itu.</p>
        </div>
        <div class="owner-actions">
            <a href="{{ route('owner.ekspor', $period->query()) }}" class="customer-btn">
                <i data-lucide="download"></i>
                <span>Ekspor CSV</span>
            </a>
        </div>
    </header>

    @include('reports.period-bar', ['route' => 'owner.dashboard'])

    {{-- KPI gabungan --}}
    <section class="owner-kpis owner-money" aria-label="Ringkasan gabungan · {{ $period->label() }}">
        <article class="owner-kpi is-primary">
            <span class="owner-kpi-label"><i data-lucide="wallet"></i> KAS MASUK BERSIH</span>
            <strong data-total="cash">{{ $rp($total['cash']) }}</strong>
            <small>{{ $period->label() }} · per tanggal bayar</small>
        </article>
        <article class="owner-kpi">
            <span class="owner-kpi-label"><i data-lucide="trending-up"></i> LABA KOTOR</span>
            <strong data-total="profit">{{ $rp($total['profit']) }}</strong>
            <small>Omzet {{ $rp($total['revenue']) }}</small>
        </article>
        <article class="owner-kpi">
            <span class="owner-kpi-label"><i data-lucide="package"></i> NILAI STOK</span>
            <strong data-total="stock_value">{{ $rp($total['stock_value']) }}</strong>
            <small>{{ $total['low_stock'] ? $total['low_stock'].' item menipis/habis' : 'Stok aman' }}</small>
        </article>
    </section>

    {{-- Alur pesanan gabungan, urutan sama dengan dashboard Admin: masuk → diproses → siap diambil → selesai, plus dibatalkan. --}}
    <div class="section-caption">
        <span>ALUR PESANAN · SEMUA TOKO</span>
        <span class="section-caption-meta">{{ $period->label() }}</span>
    </div>
    <section class="owner-kpis owner-flow" aria-label="Alur pesanan semua toko">
        <article class="owner-kpi">
            <span class="owner-kpi-label"><i data-lucide="inbox"></i> PESANAN MASUK</span>
            <strong data-flow="received">{{ $total['received'] }}</strong>
            <small>diterima</small>
        </article>
        <article class="owner-kpi">
            <span class="owner-kpi-label"><i data-lucide="wrench"></i> DIPROSES</span>
            <strong data-flow="in_progress">{{ $total['active'] }}</strong>
            <small>{{ $total['inspecting'] }} diperiksa · {{ $total['awaiting'] }} tunggu ACC · {{ $total['repairing'] }} diperbaiki</small>
        </article>
        <article class="owner-kpi">
            <span class="owner-kpi-label"><i data-lucide="package-check"></i> SIAP DIAMBIL</span>
            <strong data-flow="ready">{{ $total['ready'] }}</strong>
            <small>menunggu pelanggan</small>
        </article>
        <article class="owner-kpi">
            <span class="owner-kpi-label"><i data-lucide="circle-check"></i> SELESAI</span>
            <strong data-flow="completed">{{ $total['completed'] }}</strong>
            <small>lunas &amp; diserahkan</small>
        </article>
        <article class="owner-kpi">
            <span class="owner-kpi-label"><i data-lucide="circle-x"></i> DIBATALKAN</span>
            <strong data-flow="cancelled">{{ $total['cancelled'] }}</strong>
            <small>batal dalam periode ini</small>
        </article>
    </section>

    {{-- Perbandingan per toko --}}
    <section aria-labelledby="branch-compare">
        <div class="section-caption">
            <span id="branch-compare">PERBANDINGAN TOKO</span>
            <span class="section-caption-meta">{{ $period->label() }}</span>
        </div>
        <div class="branch-grid">
            @foreach ($rows as $row)
                @php
                    $branch = $row['branch'];
                    $share = $cashBase > 0 ? max(0, $row['cash']) / $cashBase * 100 : 0;
                    $shortName = preg_replace('/^Nayla Service\s*[–-]\s*/u', '', $branch->name) ?: $branch->name;
                @endphp
                <article @class(['branch-card', 'is-inactive' => ! $branch->is_active]) data-branch-card="{{ $branch->code }}">
                    <header class="bc-head">
                        <span class="branch-code">{{ $branch->code }}</span>
                        <div class="bc-title">
                            <strong title="{{ $branch->name }}">{{ $shortName }}</strong>
                            @if ($branch->is_active)
                                <span class="pill is-success">Aktif</span>
                            @else
                                <span class="pill is-muted">NONAKTIF</span>
                            @endif
                        </div>
                    </header>
                    <p class="bc-address" title="{{ $branch->address }}">
                        <i data-lucide="map-pin"></i>
                        <span>{{ $branch->address ?: 'Alamat belum diisi' }}</span>
                    </p>

                    <div class="bc-hero">
                        <div class="bc-hero-top">
                            <span>Kas masuk bersih</span>
                            <b>{{ number_format($share, 0, ',', '.') }}% dari total</b>
                        </div>
                        <strong>{{ $rp($row['cash']) }}</strong>
                        <div class="branch-share-track" role="img" aria-label="Porsi kas {{ $branch->code }} {{ number_format($share, 0) }} persen">
                            <div class="branch-share-fill" style="width: {{ number_format($share, 2, '.', '') }}%"></div>
                        </div>
                    </div>

                    <dl class="bc-stats">
                        <div><dt>Pesanan masuk</dt><dd>{{ $row['received'] }}</dd></div>
                        <div><dt>Diproses</dt><dd>{{ $row['active'] }}</dd></div>
                        <div><dt>Siap diambil</dt><dd>{{ $row['ready'] }}</dd></div>
                        <div><dt>Selesai</dt><dd>{{ $row['completed'] }}</dd></div>
                        <div><dt>Laba kotor</dt><dd>{{ $rp($row['profit']) }}</dd></div>
                        <div><dt>Nilai stok</dt><dd>{{ $rp($row['stock_value']) }}</dd></div>
                    </dl>

                    @if ($row['low_stock'] || $row['cost_unknown'] || $row['stuck'])
                        <div class="branch-flags">
                            @if ($row['stuck'])<a href="{{ route('owner.layanan', ['cabang' => $branch->code]) }}#stuck-title" class="pill is-danger" data-stuck-flag>{{ $row['stuck'] }} pesanan macet</a>@endif
                            @if ($row['low_stock'])<a href="{{ route('owner.stok') }}" class="pill is-warning">{{ $row['low_stock'] }} stok menipis/habis</a>@endif
                            @if ($row['cost_unknown'])<span class="pill is-danger">{{ $row['cost_unknown'] }} nota modal belum lengkap</span>@endif
                        </div>
                    @endif
                </article>
            @endforeach
        </div>
    </section>

    {{-- Detail angka --}}
    <section class="owner-panel" aria-labelledby="branch-detail">
        <div class="owner-panel-head">
            <h3 id="branch-detail">Detail Angka per Toko</h3>
            <span class="owner-meta">{{ $period->label() }}</span>
        </div>
        <div class="owner-table-wrap">
            <table class="owner-table" data-branch-table>
                <thead>
                    <tr>
                        <th scope="col">Toko</th>
                        <th scope="col">Masuk</th>
                        <th scope="col">Selesai</th>
                        <th scope="col">Dalam proses</th>
                        <th scope="col">Siap diambil</th>
                        <th scope="col">Kas masuk bersih</th>
                        <th scope="col">Omzet servis</th>
                        <th scope="col">Modal sparepart</th>
                        <th scope="col">Laba kotor</th>
                        <th scope="col">Nilai stok</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($rows as $row)
                        <tr data-branch-row="{{ $row['branch']->code }}">
                            <th scope="row" title="{{ $row['branch']->name }}">
                                <span class="table-code">{{ $row['branch']->code }}</span>
                                {{ preg_replace('/^Nayla Service\s*[–-]\s*/u', '', $row['branch']->name) ?: $row['branch']->name }}
                                @unless ($row['branch']->is_active)<span class="cell-sub">Nonaktif</span>@endunless
                            </th>
                            <td>{{ $row['received'] }}</td>
                            <td>{{ $row['completed'] }}</td>
                            <td>{{ $row['active'] }}</td>
                            <td>{{ $row['ready'] }}</td>
                            <td>{{ $rp($row['cash']) }}</td>
                            <td>{{ $rp($row['revenue']) }}</td>
                            <td>{{ $rp($row['cost']) }}</td>
                            <td>{{ $rp($row['profit']) }}</td>
                            <td>{{ $rp($row['stock_value']) }}</td>
                        </tr>
                    @endforeach
                </tbody>
                <tfoot>
                    <tr data-branch-row="TOTAL">
                        <th scope="row">Total semua toko</th>
                        <td>{{ $total['received'] }}</td>
                        <td>{{ $total['completed'] }}</td>
                        <td>{{ $total['active'] }}</td>
                        <td>{{ $total['ready'] }}</td>
                        <td>{{ $rp($total['cash']) }}</td>
                        <td>{{ $rp($total['revenue']) }}</td>
                        <td>{{ $rp($total['cost']) }}</td>
                        <td>{{ $rp($total['profit']) }}</td>
                        <td>{{ $rp($total['stock_value']) }}</td>
                    </tr>
                </tfoot>
            </table>
        </div>
        <p class="owner-note">Laba kotor = harga servis nota yang Selesai di periode ini − modal sparepart terpakai. Klaim garansi dihitung di toko yang mengerjakan. Kas masuk bersih = pembayaran − refund, per tanggal bayar.</p>
    </section>

@endsection
