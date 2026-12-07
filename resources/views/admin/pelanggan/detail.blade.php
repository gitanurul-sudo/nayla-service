@extends('admin.pelanggan.layout')

@section('title', 'Detail Pelanggan')

@section('content')

    <section class="detail-head">
        <div>
            <a href="{{ route('admin.pelanggan') }}" class="customer-back">← Daftar Pelanggan</a>
            <div class="detail-title">
                <span class="customer-avatar">{{ $customer->initials() }}</span>
                <h2>{{ $customer->name }}</h2>
            </div>
            <p>{{ $customer->displayPhone() }} · profil berlaku di seluruh cabang</p>
        </div>
        <div class="detail-actions">
            <a href="{{ route('admin.pelanggan.edit', $customer) }}" class="customer-btn primary">
                <i data-lucide="pencil"></i>
                <span>Edit Pelanggan</span>
            </a>
        </div>
    </section>

    <div class="detail-layout">
        <div class="detail-main">
            <section class="customers-card customer-form-card">
                <p class="field-label">PROFIL</p>
                <dl class="customer-detail">
                    <div><dt>Nama</dt><dd>{{ $customer->name }}</dd></div>
                    <div><dt>Nomor Telepon</dt><dd>{{ $customer->displayPhone() }}</dd></div>
                    <div class="wide"><dt>Alamat</dt><dd>{{ $customer->address ?: '—' }}</dd></div>
                    <div><dt>Terdaftar</dt><dd>{{ $customer->created_at?->locale('id')->translatedFormat('j F Y, H:i') }}</dd></div>
                    <div><dt>Terakhir Diperbarui</dt><dd>{{ $customer->updated_at?->locale('id')->translatedFormat('j F Y, H:i') }}</dd></div>
                </dl>
            </section>
        </div>

        <aside class="detail-side">
            <section class="customers-card customer-form-card">
                <p class="field-label">DI CABANG INI</p>
                <dl class="customer-detail side-list">
                    <div class="wide"><dt>Perangkat Terakhir</dt><dd data-last-device>{{ $summary['device'] ?? '—' }}</dd></div>
                    <div class="wide">
                        <dt>Status Terbaru</dt>
                        <dd data-last-status>
                            @if ($summary['status'] ?? null)
                                <span class="pill pill-{{ $summary['status_tone'] ?? 'neutral' }}">{{ $summary['status'] }}</span>
                            @else
                                —
                            @endif
                        </dd>
                    </div>
                    <div class="wide"><dt>Total Pembayaran Bersih</dt><dd class="big-value" data-net-paid>Rp {{ number_format($summary['net_paid'] ?? 0, 0, ',', '.') }}</dd></div>
                </dl>

                {{-- Tautan dari modul lain disuntikkan View Composer (AR-2): view ini tidak mengenal route modul lain. --}}
                @foreach ($customerDetailLinks ?? [] as $link)
                    <a href="{{ $link['url'] }}" class="customer-btn ghost side-link" title="{{ $link['description'] }}">
                        <i data-lucide="{{ $link['icon'] }}"></i>
                        <span>{{ $link['label'] }}</span>
                    </a>
                @endforeach
            </section>
        </aside>
    </div>

@endsection
