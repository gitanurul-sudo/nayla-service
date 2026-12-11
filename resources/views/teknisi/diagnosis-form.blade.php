@extends('teknisi.layout', ['navSection' => 'diagnosis'])

@section('title', 'Diagnosis '.$order->order_number)
@section('heading', 'Diagnosis')

@section('content')

    <section class="detail-head">
        <div>
            <a href="{{ route('teknisi.diagnosis') }}" class="customer-back">← Daftar Diagnosis</a>
            <div class="detail-title">
                <h2>{{ $order->order_number }}</h2>
                <span class="pill pill-{{ $order->service_status->tone() }}">{{ $order->service_status->label() }}</span>
                @if ($order->priority === \App\Modules\Orders\Enums\Priority::Tinggi)
                    <span class="pill pill-danger">Prioritas {{ $order->priority->label() }}</span>
                @endif
                @include('partials.waiting-badge', ['order' => $order])
            </div>
            <p>{{ $order->device_brand }} {{ $order->device_model }} · Status pesanan berjalan otomatis.</p>
        </div>
        <div class="detail-actions">
            <a href="{{ route('teknisi.pesanan.show', $order) }}" class="customer-btn ghost">
                <i data-lucide="file-text"></i><span>Detail pesanan</span>
            </a>
        </div>
    </section>

    @include('diagnosis._form', ['prefix' => 'teknisi.diagnosis', 'photoRoute' => 'teknisi.pesanan.foto', 'isAdmin' => false, 'showFlash' => false])

@endsection
