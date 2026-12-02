{{-- Ringkasan semua cabang untuk Owner (Slice 10A). Angka per cabang = query laporan Admin yang sama. --}}
@extends('owner.layout')

@php
    use App\Modules\Payments\Models\Payment;

    $rp = fn (int $value) => ($value < 0 ? '−' : '').Payment::rupiah(abs($value));
@endphp

@section('title', 'Ringkasan Cabang')
@section('heading', 'Ringkasan Cabang')

@section('content')

    <section class="customers-heading customers-heading-row">
        <div>
            <p class="eyebrow">SEMUA CABANG · BACA SAJA</p>
            <h2>Ringkasan Cabang</h2>
        </div>
        <a href="{{ route('owner.ekspor', $period->query()) }}" class="customer-btn ghost">
            <i data-lucide="download"></i>
            <span>Ekspor CSV</span>
        </a>
    </section>

    @include('reports.period-bar', ['route' => 'owner.dashboard'])

    <div class="section-caption">
        <span>GABUNGAN SEMUA CABANG</span>
        <span class="section-caption-meta">{{ $period->label() }}</span>
    </div>
    <section class="customer-stats stats-row dash-stats" aria-label="Ringkasan gabungan">
        <article class="customer-stat-card">
            <span class="stat-label">PESANAN MASUK</span>
            <strong data-total="received">{{ $total['received'] }}</strong>
            <span>{{ $total['completed'] }} selesai</span>
        </article>
        <article class="customer-stat-card">
            <span class="stat-label">DALAM PROSES</span>
            <strong data-total="active">{{ $total['active'] }}</strong>
            <span>{{ $total['ready'] }} siap diambil</span>
        </article>
        <article class="customer-stat-card is-highlight">
            <span class="stat-label">KAS MASUK BERSIH</span>
            <strong data-total="cash">{{ $rp($total['cash']) }}</strong>
            <span>per tanggal bayar</span>
        </article>
        <article class="customer-stat-card">
            <span class="stat-label">LABA KOTOR</span>
            <strong data-total="profit">{{ $rp($total['profit']) }}</strong>
            <span>omzet {{ $rp($total['revenue']) }}</span>
        </article>
        <article class="customer-stat-card">
            <span class="stat-label">NILAI STOK</span>
            <strong data-total="stock_value">{{ $rp($total['stock_value']) }}</strong>
            <span>{{ $total['low_stock'] }} item menipis/habis</span>
        </article>
    </section>

    <section class="customers-card">
        <p class="table-toolbar-title">Per Cabang</p>
        <div class="table-scroll">
            <table class="history-table" data-branch-table>
                <thead>
                    <tr>
                        <th scope="col">Cabang</th>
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
                            <th scope="row">
                                {{ $row['branch']->code }} · {{ $row['branch']->name }}
                                @unless ($row['branch']->is_active)<br><small class="badge-soft">NONAKTIF</small>@endunless
                            </th>
                            <td>{{ $row['received'] }}</td>
                            <td>{{ $row['completed'] }}</td>
                            <td>{{ $row['active'] }}</td>
                            <td>{{ $row['ready'] }}</td>
                            <td>{{ $rp($row['cash']) }}</td>
                            <td>{{ $rp($row['revenue']) }}</td>
                            <td>{{ $rp($row['cost']) }}@if ($row['cost_unknown'])<br><small>{{ $row['cost_unknown'] }} nota modal belum lengkap</small>@endif</td>
                            <td>{{ $rp($row['profit']) }}</td>
                            <td>{{ $rp($row['stock_value']) }}@if ($row['low_stock'])<br><small>{{ $row['low_stock'] }} menipis/habis</small>@endif</td>
                        </tr>
                    @endforeach
                </tbody>
                <tfoot>
                    <tr data-branch-row="TOTAL">
                        <th scope="row">Total</th>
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
        <p class="customers-description" style="margin-top:12px">Laba kotor = harga servis nota yang Selesai di periode ini − modal sparepart terpakai. Klaim garansi dihitung di cabang yang mengerjakan.</p>
    </section>

@endsection
