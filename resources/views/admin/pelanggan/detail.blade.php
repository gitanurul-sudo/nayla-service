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
                <dt>Perangkat Terakhir</dt>
                <dd data-last-device>{{ $summary['device'] ?? '—' }}</dd>
            </div>
            <div>
                <dt>Status Terbaru</dt>
                <dd data-last-status>{{ $summary['status'] ?? '—' }}</dd>
            </div>
            <div>
                <dt>Total Pembayaran Bersih (cabang ini)</dt>
                <dd data-net-paid>Rp {{ number_format($summary['net_paid'] ?? 0, 0, ',', '.') }}</dd>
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

    {{-- Tautan dari modul lain disuntikkan View Composer (AR-2): view ini tidak mengenal route modul lain. --}}
    @if (! empty($customerDetailLinks))
        <section class="customers-card customer-detail-card">
            @foreach ($customerDetailLinks as $link)
                <p class="field-label">{{ mb_strtoupper($link['label']) }}</p>
                <p class="customers-description">{{ $link['description'] }}</p>
                <a href="{{ $link['url'] }}" class="customer-btn ghost small">
                    <i data-lucide="{{ $link['icon'] }}"></i>
                    <span>{{ $link['label'] }}</span>
                </a>
            @endforeach
        </section>
    @endif

@endsection
