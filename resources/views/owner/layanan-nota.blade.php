{{-- Detail nota untuk Owner (Slice 12B). Baca saja; data akses perangkat tidak dimuat. --}}
@extends('owner.layout')

@php
    use App\Modules\Payments\Models\Payment;

    $rp = fn (?int $value) => $value === null ? 'Belum ditentukan' : Payment::rupiah($value);
    $tz = 'Asia/Jakarta';
@endphp

@section('title', $order->order_number)
@section('heading', 'Laporan Service')

@section('content')

    <header class="owner-head">
        <div>
            <a href="{{ route('owner.layanan', ['cabang' => $branch->code]) }}" class="owner-back"><i data-lucide="arrow-left"></i> Laporan Service · {{ $branch->code }}</a>
            <h2>{{ $order->order_number }}</h2>
            <p>{{ $branch->name }} · masuk {{ $order->created_at->timezone($tz)->format('d/m/Y H:i') }} · status <strong data-order-status>{{ $order->service_status->label() }}</strong></p>
        </div>
    </header>

    <div class="nota-grid">
        <section class="owner-panel" aria-labelledby="nota-info">
            <div class="owner-panel-head"><h3 id="nota-info">Pesanan</h3></div>
            <dl class="nota-list">
                <div><dt>Pelanggan</dt><dd>{{ $order->customer?->name }}<span class="cell-sub">{{ $order->customer?->displayPhone() }}</span></dd></div>
                <div><dt>Perangkat</dt><dd>{{ $order->device_brand }} {{ $order->device_model }}</dd></div>
                <div><dt>Kategori</dt><dd>{{ $order->serviceCategory?->name ?? '—' }}</dd></div>
                <div><dt>Keluhan</dt><dd class="nota-text">{{ $order->complaint }}</dd></div>
                <div><dt>Kelengkapan</dt><dd class="nota-text">{{ $order->accessories }}</dd></div>
                <div><dt>Diterima oleh</dt><dd>{{ $order->receiver?->name ?? '—' }}</dd></div>
                <div><dt>Teknisi</dt><dd>{{ $order->activeAssignment?->technician?->name ?? '—' }}</dd></div>
            </dl>
        </section>

        <section class="owner-panel" aria-labelledby="nota-bill">
            <div class="owner-panel-head">
                <h3 id="nota-bill">Tagihan</h3>
                <span class="pill no-dot is-{{ $bill['status']->tone() }}">{{ $bill['status']->label() }}</span>
            </div>
            <dl class="nota-list">
                <div><dt>Total</dt><dd data-bill="total">{{ $rp($bill['total']) }}</dd></div>
                <div><dt>Sudah dibayar</dt><dd data-bill="paid">{{ Payment::rupiah($bill['paid']) }}</dd></div>
                @if ($bill['refunded'] > 0)
                    <div><dt>Refund</dt><dd>{{ Payment::rupiah($bill['refunded']) }}</dd></div>
                @endif
                <div><dt>Sisa</dt><dd data-bill="remaining">{{ $bill['remaining'] === null ? '—' : Payment::rupiah($bill['remaining']) }}</dd></div>
            </dl>
        </section>
    </div>

    <section class="owner-panel" aria-labelledby="nota-history">
        <div class="owner-panel-head"><h3 id="nota-history">Riwayat status</h3></div>
        <div class="owner-table-wrap">
            <table class="owner-table is-text all-left">
                <thead>
                    <tr>
                        <th scope="col">Waktu</th>
                        <th scope="col">Status</th>
                        <th scope="col">Oleh</th>
                        <th scope="col">Catatan</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($order->statusHistories as $history)
                        <tr>
                            <th scope="row">{{ $history->created_at->timezone($tz)->format('d/m/Y H:i') }}</th>
                            <td><span class="pill no-dot is-{{ $history->to_status->tone() }}">{{ $history->to_status->label() }}</span></td>
                            <td>{{ $history->changer?->name ?? '—' }}</td>
                            <td class="nota-text">{{ $history->note ?: '—' }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="4" class="table-empty">Belum ada perubahan status.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </section>

@endsection
