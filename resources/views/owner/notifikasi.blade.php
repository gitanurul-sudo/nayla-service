{{-- Slice 12C (6a): notifikasi Owner — toko ditutup, tidak ditutup, selisih kas. --}}
@extends('owner.layout')

@php
    $icon = ['ditutup' => ['lock-keyhole', 'is-success'], 'selisih' => ['scale', 'is-warning'], 'tidak_ditutup' => ['triangle-alert', 'is-danger']];
@endphp

@section('title', 'Notifikasi')
@section('heading', 'Notifikasi')

@section('content')

    <header class="owner-head daily-head">
        <div>
            <span class="owner-kicker">Lonceng</span>
            <h2>Notifikasi</h2>
            <p>Laporan tutup toko dari semua cabang.</p>
        </div>
        @if ($moreUnread > 0)
            <form method="POST" action="{{ route('owner.notifikasi.baca') }}">
                @csrf
                <button type="submit" class="customer-btn ghost"><i data-lucide="check-check"></i><span>Tandai semua dibaca</span></button>
            </form>
        @endif
    </header>

    <section class="owner-panel">
        @forelse ($notifications as $notification)
            @php($data = $notification->data)
            @php($kind = $icon[$data['kind'] ?? 'ditutup'] ?? $icon['ditutup'])
            <a href="{{ route('owner.laporan-harian', ['tanggal' => $data['date'] ?? null]) }}" @class(['notif-row', 'is-unread' => $notification->read_at === null]) data-notification="{{ $data['kind'] ?? '' }}">
                <span class="notif-icon {{ $kind[1] }}"><i data-lucide="{{ $kind[0] }}"></i></span>
                <span class="notif-text">
                    <b>{{ $data['message'] ?? '' }}</b>
                    <small>{{ $notification->created_at->setTimezone('Asia/Jakarta')->locale('id')->translatedFormat('j M Y, H:i') }}</small>
                </span>
                @if ($notification->read_at === null)
                    <span class="notif-dot" aria-label="Belum dibaca"></span>
                @endif
            </a>
        @empty
            <p class="table-empty">Belum ada notifikasi.</p>
        @endforelse
    </section>

    {{ $notifications->links() }}

@endsection
