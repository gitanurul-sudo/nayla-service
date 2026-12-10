@extends('teknisi.layout', ['navSection' => $isActive ? 'antrean' : 'riwayat'])

@php($tz = config('orders.number_timezone'))
@php($fmt = fn ($date) => $date->copy()->setTimezone($tz)->locale('id')->translatedFormat('j M Y, H:i'))

@section('title', 'Pesanan '.$order->order_number)
@section('heading', 'Detail Pesanan')

@section('content')

    <section class="customers-heading">
        <a href="{{ $isActive ? route('teknisi.antrean') : route('teknisi.riwayat') }}" class="customer-back">
            ← {{ $isActive ? 'Antrean' : 'Riwayat Pekerjaan' }}
        </a>
        <p class="eyebrow">NOMOR NOTA</p>
        <h2>{{ $order->order_number }} @include('partials.waiting-badge', ['order' => $order])</h2>
        <p class="customers-description">
            @if ($isActive)
                Status berjalan otomatis: Mulai Diagnosis → Dalam Pemeriksaan. Saat Dalam Perbaikan, catat pemakaian sparepart dan tandai selesai di bagian Perbaikan.
            @else
                Penugasan akun ini sudah berakhir. Foto, PIN/pola, dan data pelanggan tidak ditampilkan.
            @endif
        </p>
        @if ($isActive)
            <a href="{{ route('teknisi.diagnosis.show', $order) }}" class="customer-btn primary" style="margin-top:8px">
                <i data-lucide="stethoscope"></i> <span>Buka Diagnosis</span>
            </a>
        @endif
    </section>

    <section class="customers-card customer-detail-card">
        <dl class="customer-detail">
            <div><dt>Status</dt><dd>{{ $order->service_status->label() }}</dd></div>
            <div><dt>Prioritas</dt><dd>{{ $order->priority->label() }}</dd></div>
            @if ($isActive)
                {{-- Data pelanggan hanya selama penugasan aktif (G1b). --}}
                <div><dt>Pelanggan</dt><dd>{{ $order->customer->name }} · {{ $order->customer->displayPhone() }}</dd></div>
            @endif
            <div><dt>Perangkat</dt><dd>{{ $order->device_brand }} {{ $order->device_model }}</dd></div>
            @if (filled($order->initial_need))
            <div class="wide"><dt>Kebutuhan awal</dt><dd>{{ $order->initial_need }}</dd></div>
            @endif
            <div><dt>Kategori</dt><dd>{{ $order->serviceCategory?->name ?? '—' }}</dd></div>
            <div><dt>Mode layanan</dt><dd>{{ $order->service_mode?->label() ?? '—' }}</dd></div>
            <div class="wide"><dt>Keluhan</dt><dd>{{ $order->complaint }}</dd></div>
            <div><dt>Kelengkapan</dt><dd>{{ $order->accessories }}</dd></div>
            <div><dt>Kondisi fisik</dt><dd>{{ $order->physical_condition }}</dd></div>
            <div><dt>Diterima</dt><dd>{{ $fmt($order->created_at) }} WIB</dd></div>
            @if ($isActive)
                <div class="wide">
                    <dt>Akses perangkat</dt>
                    <dd>
                        {{ $order->deviceAccess?->method->label() ?? '—' }}
                        @if ($hasSecret)
                            {{-- Nilai tidak ada di HTML; diambil lewat POST no-store saat tombol ditekan (G1, AC-50). --}}
                            <button type="button" class="customer-btn ghost small" id="revealAccess"
                                    data-url="{{ route('teknisi.pesanan.akses', $order) }}">
                                <i data-lucide="eye"></i> <span>Lihat</span>
                            </button>
                            <code id="accessValue" hidden></code>
                            <small class="form-hint">Setiap kali dilihat, aksi dicatat di audit keamanan.</small>
                        @endif
                    </dd>
                </div>
            @endif
        </dl>
    </section>

    {{-- Slice 5B: panel perbaikan (modul Repairs, view composer). Hanya penugasan aktif. --}}
    @if ($isActive)
        @include('repairs.technician-panel')
    @endif

    <section class="customers-card customer-form-card">
        <p class="field-label">PENUGASAN AKUN INI</p>
        <table class="history-table">
            <thead><tr><th>Mulai</th><th>Berakhir</th><th>Alasan berakhir</th></tr></thead>
            <tbody>
                @foreach ($order->assignments as $assignment)
                    <tr>
                        <td>{{ $fmt($assignment->started_at) }}</td>
                        <td>{{ $assignment->ended_at ? $fmt($assignment->ended_at) : 'Aktif' }}</td>
                        <td>{{ $assignment->end_reason ? str_replace('_', ' ', $assignment->end_reason) : '—' }}</td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    </section>

    @if ($isActive)
        <section class="customers-card customer-form-card">
            <p class="field-label">FOTO PENERIMAAN ({{ $order->photos->count() }})</p>
            @if ($order->photos->isEmpty())
                <p class="customers-description">Tidak ada foto.</p>
            @else
                <div class="photo-grid">
                    @foreach ($order->photos as $photo)
                        <figure class="photo-item">
                            <a href="{{ route('teknisi.pesanan.foto', [$order, $photo]) }}" target="_blank" rel="noopener">
                                <img src="{{ route('teknisi.pesanan.foto', [$order, $photo]) }}" alt="Foto {{ $photo->is_initial ? 'awal' : 'tambahan' }} {{ $loop->iteration }}" loading="lazy">
                            </a>
                            <figcaption>
                                <span @class(['photo-badge', 'is-initial' => $photo->is_initial])>{{ $photo->is_initial ? 'Foto awal' : 'Foto tambahan' }}</span>
                                <small>{{ $fmt($photo->created_at) }}</small>
                            </figcaption>
                        </figure>
                    @endforeach
                </div>
            @endif
        </section>
    @endif

@endsection

@if ($hasSecret)
@push('scripts')
<script @nonce>
document.addEventListener('DOMContentLoaded', function () {
    const button = document.getElementById('revealAccess');
    if (!button) return;

    const output = document.getElementById('accessValue');
    const label = button.querySelector('span');
    const token = '{{ csrf_token() }}';

    function hide() {
        output.hidden = true;
        output.textContent = '';
        label.textContent = 'Lihat';
    }

    button.addEventListener('click', async function () {
        if (!output.hidden) return hide();

        button.disabled = true;
        try {
            const response = await fetch(button.dataset.url, {
                method: 'POST',
                headers: { 'X-CSRF-TOKEN': token, 'Accept': 'application/json' },
                credentials: 'same-origin',
                cache: 'no-store',
            });
            if (!response.ok) throw new Error();
            const data = await response.json();
            output.textContent = data.value;
            output.hidden = false;
            label.textContent = 'Sembunyikan';
            // Sembunyikan otomatis agar tidak tertinggal di layar.
            setTimeout(hide, 30000);
        } catch (e) {
            alert('Nilai akses tidak dapat ditampilkan.');
        } finally {
            button.disabled = false;
        }
    });
});
</script>
@endpush
@endif
