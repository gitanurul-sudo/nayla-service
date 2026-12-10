@extends('teknisi.layout', ['navSection' => 'diagnosis'])

@section('title', 'Diagnosis')
@section('heading', 'Diagnosis')

@section('content')

    <section class="customers-heading">
        <p class="eyebrow">DIAGNOSIS PERANGKAT</p>
        <h2>Pesanan Dalam Pemeriksaan</h2>
        <p class="customers-description">Hanya pesanan yang sedang ditugaskan ke akun ini. Prioritas Tinggi di atas.</p>
    </section>

    <section class="customers-card">
        @if ($orders->isEmpty())
            <p class="customers-description">Belum ada pesanan yang perlu didiagnosis.</p>
        @else
            <table class="history-table">
                <thead><tr><th>Nota</th><th>Perangkat</th><th>Prioritas</th><th>Status diagnosis</th><th></th></tr></thead>
                <tbody>
                    @foreach ($orders as $order)
                        @php($diagnosis = $diagnoses->get($order->id))
                        <tr>
                            <td>{{ $order->order_number }}</td>
                            <td>{{ $order->device_brand }} {{ $order->device_model }} @include('partials.waiting-badge', ['order' => $order])</td>
                            <td>{{ $order->priority->label() }}</td>
                            <td>{{ ($diagnosis?->status ?? \App\Modules\Diagnosis\Enums\DiagnosisStatus::BelumDimulai)->label() }}</td>
                            <td><a href="{{ route('teknisi.diagnosis.show', $order) }}" class="customer-btn small">Buka</a></td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        @endif
    </section>

@endsection
