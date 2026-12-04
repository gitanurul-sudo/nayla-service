{{-- Keamanan akun Owner (Slice 11A). --}}
@extends('owner.layout')

@section('title', 'Keamanan')
@section('heading', 'Keamanan')

@section('content')

    <header class="owner-head">
        <div>
            <span class="owner-kicker">AKUN OWNER</span>
            <h2>Keamanan</h2>
            <p>Login Owner memakai password + kode 6 angka dari aplikasi Authenticator di HP.</p>
        </div>
    </header>

    <div class="security-grid">
        <section class="owner-panel" aria-labelledby="twofa-status">
            <div class="owner-panel-head">
                <h3 id="twofa-status">Verifikasi 2 langkah</h3>
                <span class="pill is-success">Aktif</span>
            </div>
            <div class="security-body">
            <dl class="security-list">
                <div><dt>Dipasang</dt><dd>{{ $enabledAt?->timezone('Asia/Jakarta')->format('d/m/Y H:i') }} WIB</dd></div>
                <div>
                    <dt>Kode cadangan tersisa</dt>
                    <dd data-recovery-remaining>
                        @if ($remaining <= 2)
                            <span class="pill is-warning no-dot">{{ $remaining }} dari 8</span>
                        @else
                            {{ $remaining }} dari 8
                        @endif
                    </dd>
                </div>
            </dl>
            </div>
            <p class="owner-note">HP hilang dan kode cadangan habis? Jalankan <code>php artisan nayla:two-factor-reset email-owner</code> di server, lalu pasang ulang saat login.</p>
        </section>

        <section class="owner-panel" aria-labelledby="twofa-codes">
            <div class="owner-panel-head">
                <h3 id="twofa-codes">Buat ulang kode cadangan</h3>
            </div>
            <div class="security-body">
            <p class="security-text">Kode lama langsung tidak berlaku. Pakai ini kalau kode cadangan hilang atau tinggal sedikit.</p>

            @if ($errors->default->any())
                <div class="owner-error" role="alert">{{ $errors->default->first() }}</div>
            @endif

            <form method="POST" action="{{ route('owner.keamanan.kode') }}" class="security-form">
                @csrf
                <label for="current_password">Password kamu</label>
                <input type="password" id="current_password" name="current_password" autocomplete="current-password" required>
                <button type="submit" class="customer-btn primary">
                    <i data-lucide="refresh-cw"></i><span>Buat 8 kode baru</span>
                </button>
            </form>
            </div>
        </section>

        <section class="owner-panel" aria-labelledby="twofa-reset">
            <div class="owner-panel-head">
                <h3 id="twofa-reset">Atur ulang 2FA</h3>
            </div>
            <div class="security-body">
            <p class="security-text">Ganti ke QR baru, misalnya supaya bisa dipasang di dua HP sekaligus. Setelah ini kamu langsung diminta scan QR baru; kode lama di aplikasi tidak berlaku lagi.</p>

            @if ($errors->reset->any())
                <div class="owner-error" role="alert">{{ $errors->reset->first() }}</div>
            @endif

            <form method="POST" action="{{ route('owner.keamanan.reset') }}" class="security-form" data-confirm="Atur ulang 2FA? Kode di aplikasi authenticator yang sekarang tidak akan berlaku lagi.">
                @csrf
                <label for="reset_password">Password kamu</label>
                <input type="password" id="reset_password" name="current_password" autocomplete="current-password" required>
                <label for="reset_code">Kode 2FA saat ini (6 digit) atau kode cadangan</label>
                <input type="text" id="reset_code" name="code" inputmode="numeric" autocomplete="one-time-code" maxlength="20" required>
                <button type="submit" class="customer-btn">
                    <i data-lucide="rotate-ccw"></i><span>Atur ulang 2FA</span>
                </button>
            </form>
            </div>
        </section>
    </div>

@endsection
