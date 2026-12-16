<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    @include('partials.favicon')
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="robots" content="noindex, nofollow">
    <title>Status Servis {{ $orderNumber }} | Nayla Service</title>

    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=DM+Sans:wght@400;500;600;700&family=Manrope:wght@400;500;600;700;800&display=swap" rel="stylesheet">

    @vite(['resources/css/customer-konsultasi-sukses.css', 'resources/css/customer-status-hasil.css'])
    @vite('resources/js/csp-actions.js')
</head>
<body>
@php
    use App\Modules\Orders\Enums\ServiceStatus as S;

    $tz = config('orders.number_timezone');
    $fmt = fn ($date) => $date->copy()->setTimezone($tz)->locale('id')->translatedFormat('j M Y, H:i');
    // CR-UJI-25: hanya status yang DIPUBLIKASIKAN toko yang dipakai (FR-PUB-08), bukan status internal.
    $status = $current?->service_status;
    $message = match ($status) {
        null, S::BaruDicatat => 'HP kamu sudah kami terima dan sedang antre untuk dicek teknisi.',
        S::DalamPemeriksaan => 'Teknisi sedang mengecek kerusakan HP kamu.',
        S::MenungguPersetujuan => 'Kami menunggu persetujuan biaya dari kamu. Balas pesan WhatsApp dari toko, ya.',
        S::DalamPerbaikan => 'HP kamu sedang diperbaiki teknisi.',
        S::SiapDiambil => 'HP kamu sudah selesai dan bisa diambil di toko.',
        S::Selesai => 'HP sudah diambil. Terima kasih sudah servis di Nayla Service!',
        S::Dibatalkan => 'Servis ini dibatalkan. Hubungi toko kalau ada pertanyaan.',
    };
    $tone = match ($status) {
        S::MenungguPersetujuan => 'warn',
        S::SiapDiambil, S::Selesai => 'ok',
        S::Dibatalkan => 'bad',
        default => 'info',
    };
    // Tahapan untuk pelanggan (label sengaja dibuat sederhana).
    $steps = [
        [S::BaruDicatat, 'Diterima'],
        [S::DalamPemeriksaan, 'Dicek'],
        [S::MenungguPersetujuan, 'Setuju biaya'],
        [S::DalamPerbaikan, 'Diperbaiki'],
        [S::SiapDiambil, 'Siap diambil'],
        [S::Selesai, 'Selesai'],
    ];
    $stepOrder = array_map(fn ($s) => $s[0], $steps);
    $at = $status === null ? 0 : (array_search($status, $stepOrder, true) === false ? -1 : array_search($status, $stepOrder, true));
@endphp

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

    <main class="track-page">
        <div class="track-wrap">

            {{-- Ringkasan utama --}}
            <section class="track-hero tone-{{ $tone }}">
                <div class="track-hero-top">
                    <div>
                        <p class="track-label">Nomor nota</p>
                        <h1 class="track-number">{{ $orderNumber }}</h1>
                    </div>
                    <span class="track-badge" data-public-status>{{ $status ? $status->label() : 'Pesanan diterima' }}</span>
                </div>

                <dl class="track-ident">
                    @if ($customerName)
                        <div><dt>Nama pelanggan</dt><dd data-customer-name>{{ $customerName }}</dd></div>
                    @endif
                    <div><dt>HP</dt><dd>{{ $device }}</dd></div>
                    <div><dt>Masuk</dt><dd>{{ $fmt($receivedAt) }} WIB</dd></div>
                </dl>

                <p class="track-message">{{ $message }}</p>
                @if ($current?->public_note)
                    <p class="track-note"><span>Pesan dari toko</span>{{ $current->public_note }}</p>
                @endif
                <p class="track-updated">
                    @if ($current)
                        Diperbarui {{ $fmt($current->created_at) }} WIB
                    @else
                        Belum ada update dari toko. Cek lagi nanti, ya.
                    @endif
                </p>

                @if ($status !== S::Dibatalkan)
                    <ol class="track-steps" aria-label="Tahapan servis">
                        @foreach ($steps as $i => [$stepStatus, $stepLabel])
                            <li @class(['is-done' => $i < $at, 'is-now' => $i === $at])>
                                <span class="track-step-dot" aria-hidden="true">
                                    @if ($i < $at)
                                        <svg viewBox="0 0 24 24"><path d="M5 12l5 5L20 7"/></svg>
                                    @else
                                        {{ $i + 1 }}
                                    @endif
                                </span>
                                <span class="track-step-label">{{ $stepLabel }}</span>
                            </li>
                        @endforeach
                    </ol>
                @endif
            </section>

            <div class="track-grid">
                @if ($quote)
                    <section class="track-card">
                        <p class="track-label">Estimasi biaya</p>
                        <p class="track-big" data-quote-total>Rp {{ number_format($quote->total, 0, ',', '.') }}</p>
                        <dl class="track-rows">
                            <div><dt>Lama pengerjaan</dt><dd>{{ $quote->duration }}</dd></div>
                            <div><dt>Status</dt><dd>
                                @switch($quote->status->value)
                                    @case('disetujui') Disetujui @break
                                    @case('ditolak') Tidak dilanjutkan @break
                                    @default <strong class="track-warn">Menunggu jawabanmu</strong>
                                @endswitch
                            </dd></div>
                        </dl>
                        @if (! in_array($quote->status->value, ['disetujui', 'ditolak'], true))
                            <p class="track-hint">Balas pesan WhatsApp dari toko untuk setuju atau tolak.</p>
                        @endif
                    </section>
                @endif

                {{-- Slice 6 (5a): status bayar & sisa tagihan; data dari modul Payments (view composer). --}}
                @include('payments.public-summary', ['order' => $trackingOrder])

                @if ($branchName)
                    <section class="track-card">
                        <p class="track-label">Lokasi HP kamu</p>
                        <p class="track-strong" data-branch-name>{{ $branchName }}</p>
                        @if ($branchAddress)
                            <p class="track-hint">{{ $branchAddress }}</p>
                            <a class="track-link" href="https://www.google.com/maps/search/?api=1&query={{ urlencode($branchAddress) }}" target="_blank" rel="noopener">Buka di Google Maps →</a>
                        @endif
                    </section>
                @endif
            </div>

            @if ($publications->isNotEmpty())
                <section class="track-card">
                    <p class="track-label">Riwayat update</p>
                    <ol class="track-timeline">
                        @foreach ($publications->reverse() as $publication)
                            <li @class(['is-latest' => $loop->first])>
                                <div class="track-time">{{ $fmt($publication->created_at) }}</div>
                                <div>
                                    <strong>{{ $publication->service_status->label() }}</strong>
                                    @if ($publication->public_note)
                                        <p>{{ $publication->public_note }}</p>
                                    @endif
                                </div>
                            </li>
                        @endforeach
                    </ol>
                </section>
            @endif

            <div class="track-actions">
                <form method="POST" action="{{ route('customer.status.keluar') }}">
                    @csrf
                    <button type="submit" class="track-btn">Cek nota lain</button>
                </form>
                <p class="track-hint">Simpan nomor nota ini untuk cek status lagi kapan saja.</p>
            </div>

        </div>
    </main>

</div>

</body>
</html>
