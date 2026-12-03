<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="robots" content="noindex, nofollow">
    <title>Status Servis {{ $orderNumber }} | Nayla Service</title>

    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=DM+Sans:wght@400;500;600;700&family=Manrope:wght@400;500;600;700;800&display=swap" rel="stylesheet">

    @vite(['resources/css/customer-konsultasi-sukses.css', 'resources/css/customer-status.css'])
    @vite('resources/js/csp-actions.js')
</head>
<body>
@php($tz = config('orders.number_timezone'))
@php($fmt = fn ($date) => $date->copy()->setTimezone($tz)->locale('id')->translatedFormat('j F Y, H:i'))

<div class="page-container">

    <header class="site-header">
        <nav class="navbar">
            <a href="{{ route('customer.home') }}" class="brand">
                <span class="brand-logo">N</span>
                <span>NAYLA <strong>SERVICE</strong></span>
            </a>
            <div class="nav-links" id="navLinks">
                <a href="{{ route('customer.home') }}">Beranda</a>
                <a href="{{ route('customer.layanan') }}">Layanan</a>
                <a href="{{ route('customer.lokasi') }}">Lokasi</a>
                <a href="{{ route('customer.konsultasi') }}">Konsultasi</a>
                <a href="{{ route('customer.status') }}" class="active" aria-current="page">Cek Status</a>
            </div>
        </nav>
    </header>

    <main id="cek-status" class="status-section">
        <div class="main">

            <section class="heading">
                <p class="eyebrow">STATUS SERVIS</p>
                <h1 class="order-number">{{ $orderNumber }}</h1>
                <p class="heading-desc">{{ $device }} · diterima {{ $fmt($receivedAt) }} WIB</p>
            </section>

            <section class="status-card">
                <p class="eyebrow">STATUS TERAKHIR</p>
                @if ($current)
                    <h2 class="status-title" data-public-status>{{ $current->service_status->label() }}</h2>
                    <p class="section-description">Diperbarui {{ $fmt($current->created_at) }} WIB</p>
                    @if ($current->public_note)
                        <p class="inline-notice">{{ $current->public_note }}</p>
                    @endif
                @else
                    <h2 class="status-title" data-public-status>Pesanan diterima</h2>
                    <p class="section-description">Belum ada update dari toko. Cek lagi nanti, ya.</p>
                @endif
            </section>

            @if ($quote)
                <section class="detail-card">
                    <p class="eyebrow">ESTIMASI BIAYA</p>
                    <div class="total-box">
                        <strong data-quote-total>Rp {{ number_format($quote->total, 0, ',', '.') }}</strong>
                        <span>Estimasi pengerjaan {{ $quote->duration }}</span>
                    </div>
                    <p class="section-description">
                        @switch($quote->status->value)
                            @case('disetujui') Penawaran sudah disetujui. @break
                            @case('ditolak') Penawaran tidak dilanjutkan. @break
                            @default Menunggu jawabanmu. Balas pesan WhatsApp dari toko untuk setuju atau tolak.
                        @endswitch
                    </p>
                </section>
            @endif

            {{-- Slice 6 (5a): status bayar & sisa tagihan; data dari modul Payments (view composer). --}}
            @include('payments.public-summary', ['order' => $trackingOrder])

            @if ($publications->isNotEmpty())
                <section class="detail-card">
                    <p class="eyebrow">RIWAYAT UPDATE</p>
                    <ol class="timeline">
                        @foreach ($publications->reverse() as $publication)
                            <li class="step">
                                <span class="step-dot" aria-hidden="true"></span>
                                <div>
                                    <strong>{{ $publication->service_status->label() }}</strong>
                                    <small> · {{ $fmt($publication->created_at) }} WIB</small>
                                    @if ($publication->public_note)
                                        <p>{{ $publication->public_note }}</p>
                                    @endif
                                </div>
                            </li>
                        @endforeach
                    </ol>
                </section>
            @endif

            @if ($branchName)
                <section class="detail-card">
                    <p class="eyebrow">LOKASI PERANGKAT</p>
                    <strong data-branch-name>{{ $branchName }}</strong>
                    @if ($branchAddress)
                        <p class="section-description">{{ $branchAddress }}</p>
                    @endif
                </section>
            @endif

            <form method="POST" action="{{ route('customer.status.keluar') }}" style="margin-top:16px">
                @csrf
                <button type="submit" class="button-outline">Cek nota lain</button>
            </form>

        </div>
    </main>

</div>

</body>
</html>
