@extends('admin.pesanan.layout')

@php($tz = config('orders.number_timezone'))

@section('title', 'Review Diagnosis')
@section('heading', 'Diagnosis')

@section('content')

    <section class="customers-heading">
        <p class="eyebrow">ANTREAN REVIEW</p>
        <h2>Diagnosis Menunggu Review</h2>
        <p class="customers-description">Terlama dikirim di atas. Setujui, koreksi, atau minta revisi dari halaman diagnosis.</p>
    </section>

    <section class="customers-card">
        @if ($diagnoses->isEmpty())
            <p class="customers-description">Tidak ada diagnosis yang menunggu review.</p>
        @else
            <table class="history-table">
                <thead><tr><th>Nota</th><th>Perangkat</th><th>Prioritas</th><th>Dikirim</th><th>Oleh</th><th></th></tr></thead>
                <tbody>
                    @foreach ($diagnoses as $diagnosis)
                        <tr>
                            <td>{{ $diagnosis->order->order_number }}</td>
                            <td>{{ $diagnosis->order->device_brand }} {{ $diagnosis->order->device_model }}</td>
                            <td>{{ $diagnosis->order->priority->label() }}</td>
                            <td>{{ $diagnosis->submitted_at?->copy()->setTimezone($tz)->locale('id')->translatedFormat('j M Y, H:i') }}</td>
                            <td>{{ $diagnosis->latestVersion?->editor?->name ?? '—' }}</td>
                            <td><a href="{{ route('admin.diagnosis.show', $diagnosis->order) }}" class="customer-btn small">Review</a></td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
            @if ($diagnoses->hasPages())
                <nav class="customer-pagination" style="margin-top:12px">{{ $diagnoses->links() }}</nav>
            @endif
        @endif
    </section>

@endsection
