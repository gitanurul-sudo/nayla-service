@extends('teknisi.layout', ['navSection' => $isActive ? 'antrean' : 'riwayat'])

@php($tz = config('orders.number_timezone'))
@php($fmt = fn ($date) => $date->copy()->setTimezone($tz)->locale('id')->translatedFormat('j M Y, H:i'))

@section('title', 'Pesanan '.$order->order_number)
@section('heading', 'Detail Pesanan')

@section('content')

    <section class="detail-head">
        <div>
            <a href="{{ $isActive ? route('teknisi.antrean') : route('teknisi.riwayat') }}" class="customer-back">
                ← {{ $isActive ? 'Antrean' : 'Riwayat Pekerjaan' }}
            </a>
            <div class="detail-title">
                <h2>{{ $order->order_number }}</h2>
                <span class="pill pill-{{ $order->service_status->tone() }}">{{ $order->service_status->label() }}</span>
                @if ($order->priority === \App\Modules\Orders\Enums\Priority::Tinggi)
                    <span class="pill pill-danger">Prioritas {{ $order->priority->label() }}</span>
                @endif
                @include('partials.waiting-badge', ['order' => $order])
            </div>
            @if ($isActive && $order->service_status->technicianStep())
                <p class="tech-next-step"><i data-lucide="arrow-right-circle" aria-hidden="true"></i> Langkah berikutnya: <strong>{{ $order->service_status->technicianStep() }}</strong></p>
            @elseif (! $isActive)
                <p>Penugasan akun ini sudah berakhir. Foto, PIN/pola, dan data pelanggan tidak ditampilkan.</p>
            @endif
        </div>
        @if ($isActive)
            <div class="detail-actions">
                @if ($order->service_status === \App\Modules\Orders\Enums\ServiceStatus::DalamPerbaikan)
                    <a href="{{ route('teknisi.diagnosis.show', $order) }}" class="customer-btn ghost"><i data-lucide="stethoscope"></i><span>Lihat hasil diagnosis</span></a>
                @else
                    <a href="{{ route('teknisi.diagnosis.show', $order) }}" class="customer-btn primary"><i data-lucide="stethoscope"></i><span>Buka Diagnosis</span></a>
                @endif
            </div>
        @endif
    </section>

    @php($repairFirst = $order->service_status === \App\Modules\Orders\Enums\ServiceStatus::DalamPerbaikan)
    @if ($isActive && $repairFirst)
        @include('repairs.technician-panel')
    @endif

    <section class="customers-card customer-form-card tech-device-card">
        <p class="field-label">HP &amp; KELUHAN</p>
        <div class="tech-device-main">
            <strong class="tech-device-name">{{ $order->device_brand }} {{ $order->device_model }}</strong>
            <p class="tech-complaint">“{{ $order->complaint }}”</p>
        </div>
        <dl class="customer-detail">
            @if (filled($order->initial_need))
                <div><dt>Permintaan pelanggan</dt><dd>{{ $order->initial_need }}</dd></div>
            @endif
            <div><dt>Kondisi fisik saat masuk</dt><dd>{{ $order->physical_condition }}</dd></div>
            <div><dt>Kelengkapan</dt><dd>{{ $order->accessories }}</dd></div>
            @if ($isActive)
                <div>
                    <dt>Kunci layar (PIN/pola)</dt>
                    <dd>
                        {{ $order->deviceAccess?->method->label() ?? 'Tidak ada' }}
                        @if ($hasSecret)
                            {{-- Nilai tidak ada di HTML; diambil lewat POST no-store saat tombol ditekan (G1, AC-50). --}}
                            <button type="button" class="customer-btn ghost small" id="revealAccess"
                                    data-url="{{ route('teknisi.pesanan.akses', $order) }}">
                                <i data-lucide="eye"></i> <span>Lihat</span>
                            </button>
                            <code id="accessValue" hidden></code>
                            <small class="form-hint">Tercatat setiap kali dilihat.</small>
                        @endif
                    </dd>
                </div>
            @endif
        </dl>

        <p class="field-label tech-sub-label">PELANGGAN</p>
        <dl class="customer-detail">
            @if ($isActive)
                {{-- Data pelanggan hanya selama penugasan aktif (G1b). --}}
                <div><dt>Nama</dt><dd>{{ $order->customer->name }} · {{ $order->customer->displayPhone() }}</dd></div>
            @endif
            <div><dt>Menunggu di toko?</dt><dd>{{ $order->service_mode === \App\Modules\Orders\Enums\ServiceMode::Ditunggu ? 'Ya, pelanggan menunggu' : ($order->service_mode?->label() ?? '—') }}</dd></div>
            <div><dt>Diterima</dt><dd>{{ $fmt($order->created_at) }} WIB</dd></div>
            <div><dt>Kategori</dt><dd>{{ $order->serviceCategory?->name ?? '—' }}</dd></div>
        </dl>
    </section>

    {{-- Slice 5B: panel perbaikan (modul Repairs). Saat Dalam Perbaikan tampil paling atas (CR-UJI-17). --}}
    @if ($isActive && ! $repairFirst)
        @include('repairs.technician-panel')
    @endif

    <details class="customers-card customer-form-card tech-assign">
        <summary class="field-label">RIWAYAT PENUGASAN ({{ $order->assignments->count() }})</summary>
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
    </details>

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
