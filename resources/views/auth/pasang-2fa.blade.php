{{-- Pasang 2FA, wajib untuk Owner (Slice 11A). --}}
@extends('auth.shell')

@section('title', 'Pasang 2FA')
@section('promo-label', 'WAJIB UNTUK OWNER')
@section('promo-title')Kunci kedua.<br><span>Hanya di HP kamu.</span>@endsection
@section('promo-text')Akun Owner bisa melihat semua toko. Dengan 2FA, orang yang tahu password tetap tidak bisa masuk tanpa HP kamu.@endsection

@section('card')
    <p class="auth-eyebrow">PASANG 2FA · SEKALI SAJA</p>
    <h2>Scan kode QR</h2>

    <ol class="twofa-steps">
        <li>Pasang <strong>Google Authenticator</strong> atau <strong>Microsoft Authenticator</strong> di HP (gratis).</li>
        <li>Di aplikasi, pilih <strong>tambah akun → scan QR</strong>, arahkan ke kode di bawah.</li>
        <li>Ketik kode 6 angka yang muncul di aplikasi.</li>
    </ol>

    <div class="twofa-qr" aria-label="Kode QR 2FA">{!! $qrSvg !!}</div>

    <details class="twofa-manual">
        <summary>Tidak bisa scan? Ketik kunci manual</summary>
        <code data-twofa-secret>{{ $secret }}</code>
    </details>

    @if ($errors->any())
        <div class="auth-alert error" role="alert">{{ $errors->first() }}</div>
    @endif

    <form method="POST" action="{{ route('two-factor.confirm') }}" novalidate>
        @csrf
        <div class="form-group">
            <label for="code">Kode 6 angka dari aplikasi</label>
            <div class="input-wrap">
                <i data-lucide="key-round"></i>
                <input type="text" id="code" name="code" inputmode="numeric" pattern="[0-9 ]*" maxlength="7" autocomplete="one-time-code" class="otp-input" placeholder="123456" required>
            </div>
        </div>

        <button type="submit" class="auth-submit">
            Aktifkan 2FA
            <i data-lucide="arrow-right"></i>
        </button>
    </form>

    <div class="auth-divider"><span>ATAU</span></div>
    <form method="POST" action="{{ route('logout') }}">
        @csrf
        <button type="submit" class="customer-link" style="background:none;border:0;cursor:pointer">
            <i data-lucide="log-out"></i> Keluar
        </button>
    </form>
@endsection
