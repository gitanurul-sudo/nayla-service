{{-- Setelah 2FA aktif: kode cadangan tampil sekali (no-store). --}}
@extends('auth.shell')

@section('title', 'Kode Cadangan')
@section('promo-title')2FA aktif.<br><span>Simpan kode cadangan.</span>@endsection
@section('promo-text')Kalau HP hilang atau rusak, kode cadangan adalah satu-satunya jalan masuk tanpa bantuan teknis.@endsection

@section('card')
    <div class="auth-icon"><i data-lucide="badge-check"></i></div>
    <p class="auth-eyebrow">2FA BERHASIL DIPASANG</p>
    <h2>Kode cadangan</h2>

    @include('auth.partials.recovery-codes', ['codes' => $codes])

    <a href="{{ $next }}" class="auth-submit" style="text-decoration:none">
        Sudah saya simpan, lanjut
        <i data-lucide="arrow-right"></i>
    </a>
@endsection
