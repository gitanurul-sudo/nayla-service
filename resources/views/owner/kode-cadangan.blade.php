{{-- Kode cadangan baru: tampil sekali (no-store). --}}
@extends('owner.layout')

@section('title', 'Kode Cadangan Baru')
@section('heading', 'Keamanan')

@section('content')

    <section class="credential-card" aria-labelledby="codes-title">
        <div>
            <span class="credential-icon"><i data-lucide="badge-check"></i></span>
        </div>
        <div>
            <h2 id="codes-title">Kode cadangan baru</h2>
            <p class="credential-sub">Kode lama sudah tidak berlaku.</p>
        </div>

        @include('auth.partials.recovery-codes', ['codes' => $codes])

        <a href="{{ route('owner.keamanan') }}" class="customer-btn primary" style="justify-content:center">Sudah saya simpan, kembali</a>
    </section>

@endsection
