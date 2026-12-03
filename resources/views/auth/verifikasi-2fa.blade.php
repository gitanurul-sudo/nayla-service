{{-- Langkah kedua login (Slice 11A). --}}
@extends('auth.shell')

@section('title', 'Verifikasi Login')
@section('promo-title')Satu langkah lagi.<br><span>Buka aplikasi Authenticator.</span>@endsection
@section('promo-text')Password saja tidak cukup untuk akun Owner. Kode 6 angka di HP berganti tiap 30 detik.@endsection

@section('card')
    <div class="auth-icon"><i data-lucide="smartphone"></i></div>

    <p class="auth-eyebrow">VERIFIKASI 2 LANGKAH</p>
    <h2>{{ $useRecovery ? 'Pakai kode cadangan' : 'Masukkan kode' }}</h2>
    <p class="auth-description">
        @if ($useRecovery)
            Ketik salah satu kode cadangan yang kamu simpan saat memasang 2FA. Tiap kode hanya berlaku sekali.
        @else
            Buka Google / Microsoft Authenticator, lalu ketik kode 6 angka untuk Nayla Service.
        @endif
    </p>

    @if ($errors->any())
        <div class="auth-alert error" role="alert">{{ $errors->first() }}</div>
    @endif

    <form method="POST" action="{{ route('two-factor.verify') }}" novalidate>
        @csrf

        @if ($useRecovery)
            <div class="form-group">
                <label for="recovery_code">Kode cadangan</label>
                <div class="input-wrap">
                    <i data-lucide="life-buoy"></i>
                    <input type="text" id="recovery_code" name="recovery_code" autocomplete="off" autocapitalize="characters" spellcheck="false" placeholder="XXXXX-XXXXX" required autofocus>
                </div>
            </div>
        @else
            <div class="form-group">
                <label for="code">Kode 6 angka</label>
                <div class="input-wrap">
                    <i data-lucide="key-round"></i>
                    <input type="text" id="code" name="code" inputmode="numeric" pattern="[0-9 ]*" maxlength="7" autocomplete="one-time-code" class="otp-input" placeholder="123456" required autofocus>
                </div>
            </div>
        @endif

        <button type="submit" class="auth-submit">
            Masuk
            <i data-lucide="arrow-right"></i>
        </button>
    </form>

    <div class="auth-divider"><span>ATAU</span></div>
    <div class="twofa-links">
        @if ($useRecovery)
            <a href="{{ route('two-factor.challenge') }}" class="customer-link"><i data-lucide="smartphone"></i> Pakai kode dari HP</a>
        @else
            <a href="{{ route('two-factor.challenge', ['cadangan' => 1]) }}" class="customer-link"><i data-lucide="life-buoy"></i> HP tidak ada? Pakai kode cadangan</a>
        @endif
        <a href="{{ route('login') }}" class="customer-link"><i data-lucide="arrow-left"></i> Kembali ke login</a>
    </div>
@endsection
