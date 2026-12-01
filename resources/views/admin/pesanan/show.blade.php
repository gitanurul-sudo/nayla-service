@extends('admin.pesanan.layout')

@section('title', 'Pesanan '.$order->order_number)
@section('heading', 'Detail Pesanan')

@section('content')

    <section class="customers-heading">
        <a href="{{ route('admin.pesanan') }}" class="customer-back">← Daftar Pesanan</a>
        <p class="eyebrow">NOMOR NOTA</p>
        <h2>{{ $order->order_number }}</h2>
        <p class="customers-description">
            Data penerimaan terkunci. Detail lengkap, foto, dan koreksi tersedia di tahap berikutnya.
        </p>
    </section>

    <section class="customers-card customer-detail-card">
        <dl class="customer-detail">
            <div>
                <dt>Status</dt>
                <dd>{{ $order->service_status->label() }}</dd>
            </div>
            <div>
                <dt>Prioritas</dt>
                <dd>{{ $order->priority->label() }}</dd>
            </div>
            <div>
                <dt>Pelanggan</dt>
                <dd>{{ $order->customer->name }} · {{ $order->customer->displayPhone() }}</dd>
            </div>
            <div>
                <dt>Perangkat</dt>
                <dd>{{ $order->device_brand }} {{ $order->device_model }}</dd>
            </div>
            <div class="wide">
                <dt>Kebutuhan awal</dt>
                <dd>{{ $order->initial_need }}</dd>
            </div>
            <div>
                <dt>Kategori</dt>
                <dd>{{ $order->serviceCategory?->name ?? '—' }}</dd>
            </div>
            <div>
                <dt>Mode layanan</dt>
                <dd>{{ $order->service_mode?->label() ?? '—' }}</dd>
            </div>
            <div class="wide">
                <dt>Keluhan</dt>
                <dd>{{ $order->complaint }}</dd>
            </div>
            <div>
                <dt>Kelengkapan</dt>
                <dd>{{ $order->accessories }}</dd>
            </div>
            <div>
                <dt>Kondisi fisik</dt>
                <dd>{{ $order->physical_condition }}</dd>
            </div>
            <div>
                <dt>Akses perangkat</dt>
                {{-- Hanya metode; nilai rahasia tidak pernah dikirim di HTML (G1). --}}
                <dd>{{ $order->deviceAccess?->method->label() ?? '—' }}</dd>
            </div>
            <div>
                <dt>Kontak alternatif</dt>
                <dd>
                    @if ($order->alt_phone)
                        {{ \App\Support\WhatsApp\WhatsAppNumber::display($order->alt_phone) }}
                        @if ($order->alt_contact_name) ({{ $order->alt_contact_name }}) @endif
                    @else
                        —
                    @endif
                </dd>
            </div>
            <div>
                <dt>Foto penerimaan</dt>
                <dd>{{ $order->photos_count }} foto</dd>
            </div>
            <div>
                <dt>Diterima</dt>
                <dd>
                    {{ $order->created_at->copy()->setTimezone(config('orders.number_timezone'))->locale('id')->translatedFormat('j F Y, H:i') }} WIB
                    oleh {{ $order->receiver->name }}
                </dd>
            </div>
        </dl>
    </section>

@endsection
