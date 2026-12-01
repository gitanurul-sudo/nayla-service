@extends('admin.pesanan.layout')

@section('title', 'Riwayat '.$customer->name)
@section('heading', 'Riwayat Servis')

@section('content')

    <section class="customers-heading">
        <a href="{{ route('admin.pelanggan.show', $customer) }}" class="customer-back">← Profil Pelanggan</a>
        <p class="eyebrow">RIWAYAT SERVIS · CABANG INI</p>
        <h2>{{ $customer->name }}</h2>
        <p class="customers-description">{{ $customer->displayPhone() }} · Hanya pesanan di cabang Anda yang ditampilkan.</p>
    </section>

    <section class="customers-card customer-form-card">
        @include('admin.pesanan.partials.history-table', ['orders' => $orders])

        @if ($orders->hasPages())
            <nav class="customer-pagination" aria-label="Navigasi halaman riwayat">
                @if ($orders->onFirstPage())
                    <span class="customer-btn small disabled" aria-disabled="true">Sebelumnya</span>
                @else
                    <a href="{{ $orders->previousPageUrl() }}" class="customer-btn small" rel="prev">Sebelumnya</a>
                @endif

                <span class="page-info">Halaman {{ $orders->currentPage() }} dari {{ $orders->lastPage() }}</span>

                @if ($orders->hasMorePages())
                    <a href="{{ $orders->nextPageUrl() }}" class="customer-btn small" rel="next">Berikutnya</a>
                @else
                    <span class="customer-btn small disabled" aria-disabled="true">Berikutnya</span>
                @endif
            </nav>
        @endif
    </section>

@endsection
