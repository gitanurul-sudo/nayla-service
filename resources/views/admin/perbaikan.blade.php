@extends('admin.pesanan.layout')

@section('title', 'Perbaikan Perlu Tindakan')
@section('heading', 'Pesanan')

@section('content')

    <section class="customers-heading">
        <a href="{{ route('admin.pesanan') }}" class="customer-back">← Daftar Pesanan</a>
        <p class="eyebrow">CABANG INI</p>
        <h2>Perbaikan Perlu Tindakan</h2>
        <p class="customers-description">Cek hasil perbaikan sebelum Siap Diambil, dan kirim penawaran revisi untuk kerusakan tambahan.</p>
    </section>

    <section class="customers-card customer-form-card">
        <p class="field-label">MENUNGGU CEK ADMIN ({{ $awaiting->count() }})</p>
        @if ($awaiting->isEmpty())
            <p class="customers-description">Tidak ada.</p>
        @else
            <table class="history-table">
                <thead><tr><th>Nota</th><th>Perangkat</th><th>Prioritas</th><th>Teknisi</th><th></th></tr></thead>
                <tbody>
                    @foreach ($awaiting as $order)
                        <tr data-awaiting-order="{{ $order->id }}">
                            <td>{{ $order->order_number }}</td>
                            <td>{{ $order->device_brand }} {{ $order->device_model }}</td>
                            <td>{{ $order->priority->label() }}</td>
                            <td>{{ $order->activeAssignment?->technician?->name ?? '—' }}</td>
                            <td><a href="{{ route('admin.pesanan.show', $order) }}#perbaikan" class="customer-btn ghost small">Cek</a></td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        @endif
    </section>

    <section class="customers-card customer-form-card">
        <p class="field-label">LAPORAN KERUSAKAN TAMBAHAN ({{ $extraDamage->count() }})</p>
        @if ($extraDamage->isEmpty())
            <p class="customers-description">Tidak ada.</p>
        @else
            <table class="history-table">
                <thead><tr><th>Nota</th><th>Perangkat</th><th>Prioritas</th><th></th></tr></thead>
                <tbody>
                    @foreach ($extraDamage as $order)
                        <tr data-extra-damage-order="{{ $order->id }}">
                            <td>{{ $order->order_number }}</td>
                            <td>{{ $order->device_brand }} {{ $order->device_model }}</td>
                            <td>{{ $order->priority->label() }}</td>
                            <td><a href="{{ route('admin.diagnosis.show', $order) }}#penawaran" class="customer-btn ghost small">Kirim Revisi</a></td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        @endif
    </section>

@endsection
