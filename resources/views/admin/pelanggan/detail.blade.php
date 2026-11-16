@extends('admin.pelanggan.layout')

@section('title', 'Detail Pelanggan')

@section('content')

    <section class="customers-heading customers-heading-row">
        <div>
            <a href="{{ route('admin.pelanggan') }}" class="customer-back">← Daftar Pelanggan</a>
            <p class="eyebrow">DETAIL PELANGGAN</p>
            <h2>{{ $customer->name }}</h2>
        </div>

        <a href="{{ route('admin.pelanggan.edit', $customer) }}" class="customer-btn primary">
            <i data-lucide="pencil"></i>
            <span>Edit Pelanggan</span>
        </a>
    </section>

    <section class="customers-card customer-detail-card">
        <dl class="customer-detail">
            <div>
                <dt>Nama</dt>
                <dd>{{ $customer->name }}</dd>
            </div>
            <div>
                <dt>Nomor Telepon</dt>
                <dd>{{ $customer->displayPhone() }}</dd>
            </div>
            <div class="wide">
                <dt>Alamat</dt>
                <dd>{{ $customer->address ?: '—' }}</dd>
            </div>
            <div>
                <dt>Terdaftar</dt>
                <dd>{{ $customer->created_at?->locale('id')->translatedFormat('j F Y, H:i') }}</dd>
            </div>
            <div>
                <dt>Terakhir Diperbarui</dt>
                <dd>{{ $customer->updated_at?->locale('id')->translatedFormat('j F Y, H:i') }}</dd>
            </div>
        </dl>
    </section>

    <section class="customers-card customer-detail-card">
        <p class="field-label">RIWAYAT SERVIS</p>
        <p class="customers-description">
            Riwayat servis lintas cabang akan tampil setelah modul Pesanan Servis tersedia.
        </p>
    </section>

@endsection
