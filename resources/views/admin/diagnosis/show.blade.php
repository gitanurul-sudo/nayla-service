@extends('admin.pesanan.layout')

@section('title', 'Diagnosis '.$order->order_number)
@section('heading', 'Diagnosis')

@section('content')

    <section class="customers-heading">
        <a href="{{ route('admin.pesanan.show', $order) }}" class="customer-back">← Detail Pesanan</a>
        <p class="eyebrow">DIAGNOSIS · NOMOR NOTA</p>
        <h2>{{ $order->order_number }}</h2>
        <p class="customers-description">Admin dan Teknisi mengisi diagnosis yang sama. Bila disimpan bersamaan, yang kedua diminta muat ulang.</p>
    </section>

    @include('diagnosis._form', ['prefix' => 'admin.diagnosis', 'photoRoute' => 'admin.pesanan.foto', 'isAdmin' => true, 'showFlash' => false])

    @include('repairs.extra-damage-alert')

    @include('admin.diagnosis._quote')

@endsection
