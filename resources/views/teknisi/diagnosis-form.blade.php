@extends('teknisi.layout', ['navSection' => 'diagnosis'])

@section('title', 'Diagnosis '.$order->order_number)
@section('heading', 'Diagnosis')

@section('content')

    <section class="customers-heading">
        <a href="{{ route('teknisi.diagnosis') }}" class="customer-back">← Daftar Diagnosis</a>
        <p class="eyebrow">NOMOR NOTA</p>
        <h2>{{ $order->order_number }}</h2>
        <p class="customers-description">
            <a href="{{ route('teknisi.pesanan.show', $order) }}">Lihat detail pesanan</a> · Status pesanan diubah oleh Admin.
        </p>
    </section>

    @include('diagnosis._form', ['prefix' => 'teknisi.diagnosis', 'photoRoute' => 'teknisi.pesanan.foto', 'isAdmin' => false, 'showFlash' => true])

@endsection
