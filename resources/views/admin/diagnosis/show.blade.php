@extends('admin.pesanan.layout')

@section('title', 'Diagnosis '.$order->order_number)
@section('heading', 'Diagnosis')

@section('content')

    <section class="detail-head">
        <div>
            <a href="{{ route('admin.pesanan.show', $order) }}" class="customer-back">← Detail Pesanan</a>
            <div class="detail-title">
                <h2>{{ $order->order_number }}</h2>
                <span class="pill pill-{{ $order->service_status->tone() }}">{{ $order->service_status->label() }}</span>
            </div>
            <p>{{ $order->device_brand }} {{ $order->device_model }} · Admin dan Teknisi mengisi diagnosis yang sama. Bila disimpan bersamaan, yang kedua diminta muat ulang.</p>
        </div>
    </section>

    @include('diagnosis._form', ['prefix' => 'admin.diagnosis', 'photoRoute' => 'admin.pesanan.foto', 'isAdmin' => true, 'showFlash' => false])

    @include('repairs.extra-damage-alert')

    @include('admin.diagnosis._quote')

@endsection
