{{-- Konsultasi Admin dari database (Slice 2; §16.8, CONSULT-01). Data hanya cabang login. --}}
@php($tz = config('consultations.timezone'))
@php($local = fn ($date) => $date->copy()->setTimezone($tz)->locale('id'))
@php($badge = fn ($status) => $status === \App\Modules\Consultations\Enums\ConsultationStatus::BelumDihubungi ? 'belum' : 'sudah')
@php($filters = array_filter(['q' => $keyword, 'status' => $status?->value, 'tanggal' => $date, 'page' => $consultations->currentPage() > 1 ? $consultations->currentPage() : null]))
@extends('layouts.admin')

@section('title', 'Konsultasi')
@section('heading', 'Konsultasi')
@section('main-class', 'consult-page')

@section('nav-konsultasi-count')
    @if ($counts['pending'] > 0)<span class="nav-count">{{ $counts['pending'] }}</span>@endif
@endsection

@push('styles')
    @vite('resources/css/admin-konsultasi.css')
@endpush

@section('content')
    <section class="consult-intro">
        <div><p class="consult-eyebrow">KELOLA KONSULTASI</p><h2>Konsultasi</h2><p>Konsultasi dari form website untuk cabang ini. Data tampil persis sesuai kiriman.</p></div>
        <div class="consult-source"><i data-lucide="laptop"></i><span>Dari Form Konsultasi Website</span></div>
    </section>

    <section class="consult-stats" aria-label="Ringkasan konsultasi">
        <article class="consult-stat"><span class="consult-stat-icon"><i data-lucide="message-square"></i></span><div><p>Konsultasi Masuk</p><strong data-count="total">{{ $counts['total'] }}</strong></div></article>
        <article class="consult-stat"><span class="consult-stat-icon"><i data-lucide="clock-3"></i></span><div><p>Belum Dihubungi</p><strong data-count="pending">{{ $counts['pending'] }}</strong></div></article>
        <article class="consult-stat"><span class="consult-stat-icon is-green"><i data-lucide="phone"></i></span><div><p>Sudah Dihubungi</p><strong data-count="done">{{ $counts['done'] }}</strong></div></article>
    </section>

    <section class="consult-workspace">
        <article class="consult-panel consult-list">
            <div class="consult-panel-title"><h3>Daftar Konsultasi</h3><p>Terbaru di atas.</p></div>

            <form method="GET" action="{{ route('admin.konsultasi') }}" class="consult-filters">
                <label class="consult-search"><i data-lucide="search"></i><input name="q" type="search" value="{{ $keyword }}" maxlength="100" placeholder="Cari kode, nama, no. WA, atau perangkat..." aria-label="Cari konsultasi"></label>
                <select name="status" aria-label="Filter status">
                    <option value="">Semua Status</option>
                    @foreach ($statuses as $option)
                        <option value="{{ $option->value }}" @selected($status === $option)>{{ $option->label() }}</option>
                    @endforeach
                </select>
                <input name="tanggal" type="date" value="{{ $date }}" aria-label="Filter tanggal" title="Semua tanggal jika kosong">
                <button type="submit" class="consult-filter-button"><i data-lucide="list-filter"></i><span>Terapkan</span></button>
                @if ($filters)
                    <a href="{{ route('admin.konsultasi') }}" class="consult-filter-button"><span>Reset</span></a>
                @endif
            </form>

            <div class="consult-table-wrap">
                <table class="consult-table">
                    <thead><tr><th>KD KONSULTASI</th><th>PELANGGAN</th><th>WHATSAPP</th><th>PERANGKAT</th><th>KELUHAN</th><th>TANGGAL</th><th>STATUS</th><th>AKSI</th></tr></thead>
                    <tbody>
                        @foreach ($consultations as $item)
                            <tr @class(['is-selected' => $selected?->is($item)])>
                                <td class="consult-id">{{ $item->code }}</td>
                                <td class="consult-name">{{ $item->name }}</td>
                                <td>{{ $item->displayWhatsapp() }}</td>
                                <td>{{ $item->device_model }}</td>
                                <td><span class="consult-truncate" title="{{ $item->complaint }}">{{ \Illuminate\Support\Str::limit($item->complaint, 60) }}</span></td>
                                <td>{{ $local($item->created_at)->translatedFormat('j M Y') }}<span class="consult-time">{{ $local($item->created_at)->format('H:i') }}</span></td>
                                <td><span class="consult-badge {{ $badge($item->status) }}"><span class="consult-dot"></span>{{ $item->status->label() }}</span></td>
                                <td><a href="{{ route('admin.konsultasi', [...$filters, 'pilih' => $item->id]) }}" class="consult-row-action">Lihat Detail <i data-lucide="arrow-right"></i></a></td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>

            @if ($consultations->isEmpty())
                <p class="consult-empty">{{ $filters ? 'Tidak ada konsultasi yang sesuai dengan filter.' : 'Belum ada konsultasi masuk.' }}</p>
            @endif

            @if ($consultations->hasPages())
                <nav class="consult-filters" aria-label="Navigasi halaman konsultasi">
                    @unless ($consultations->onFirstPage())
                        <a href="{{ $consultations->previousPageUrl() }}" class="consult-filter-button" rel="prev">Sebelumnya</a>
                    @endunless
                    <span>Halaman {{ $consultations->currentPage() }} dari {{ $consultations->lastPage() }}</span>
                    @if ($consultations->hasMorePages())
                        <a href="{{ $consultations->nextPageUrl() }}" class="consult-filter-button" rel="next">Berikutnya</a>
                    @endif
                </nav>
            @endif
        </article>

        <article class="consult-panel consult-detail">
            <div class="consult-detail-heading"><span class="consult-detail-icon"><i data-lucide="info"></i></span><div><h3>Detail Konsultasi</h3><p>Data ini berasal dari form konsultasi di website.</p></div></div>

            @if ($selected)
                <div class="consult-detail-row"><span><i data-lucide="hash"></i> KD Konsultasi</span><strong>{{ $selected->code }}</strong></div>
                <div class="consult-detail-row"><span><i data-lucide="user-round"></i> Nama</span><strong>{{ $selected->name }}</strong></div>
                <div class="consult-detail-row"><span><i data-lucide="message-circle"></i> WhatsApp</span><strong>{{ $selected->displayWhatsapp() }}</strong></div>
                <div class="consult-detail-row"><span><i data-lucide="smartphone"></i> Perangkat</span><strong>{{ $selected->device_model }}</strong></div>
                <div class="consult-detail-row"><span><i data-lucide="calendar"></i> Dikirim</span><strong>{{ $local($selected->created_at)->translatedFormat('j M Y, H:i') }} WIB</strong></div>
                <div class="consult-detail-description"><label><i data-lucide="file-text"></i> Deskripsi Masalah</label><p style="white-space:pre-line">{{ $selected->complaint }}</p></div>
                <div class="consult-detail-photos">
                    <label><i data-lucide="image"></i> Lampiran Foto</label>
                    <div class="consult-photos">
                        @if ($selected->hasPhoto())
                            <a href="{{ route('admin.konsultasi.foto', $selected) }}" target="_blank" rel="noopener">
                                <img src="{{ route('admin.konsultasi.foto', $selected) }}" alt="Lampiran konsultasi {{ $selected->code }}" loading="lazy">
                            </a>
                        @else
                            <div class="consult-photo-empty">Tidak ada lampiran foto</div>
                        @endif
                    </div>
                </div>
                <div class="consult-detail-status"><span><i data-lucide="flag"></i> Status</span><span class="consult-badge {{ $badge($selected->status) }}"><span class="consult-dot"></span>{{ $selected->status->label() }}</span></div>

                @if ($selected->contactAttempts->isNotEmpty())
                    <div class="consult-detail-description">
                        <label><i data-lucide="history"></i> Riwayat Kontak ({{ $selected->contactAttempts->count() }})</label>
                        @foreach ($selected->contactAttempts as $attempt)
                            <p>{{ $local($attempt->created_at)->translatedFormat('j M Y, H:i') }} · {{ $attempt->contactor->name }}</p>
                        @endforeach
                    </div>
                @endif

                {{-- POST mencatat kontak lalu redirect ke wa.me di tab baru (CONSULT-01). --}}
                <form method="POST" action="{{ route('admin.konsultasi.hubungi', $selected) }}" target="_blank" id="contactForm">
                    @csrf
                    <button type="submit" @class(['consult-wa-button', 'is-contacted' => $badge($selected->status) === 'sudah'])>
                        <i data-lucide="message-circle"></i>
                        <span>{{ $badge($selected->status) === 'belum' ? 'Hubungi via WhatsApp' : 'Hubungi Lagi via WhatsApp' }}</span>
                        <i data-lucide="{{ $badge($selected->status) === 'belum' ? 'arrow-right' : 'external-link' }}"></i>
                    </button>
                </form>
            @else
                <p class="consult-empty">Pilih konsultasi untuk melihat detail.</p>
            @endif
        </article>
    </section>
@endsection

@push('scripts')
<script @nonce>
// Setelah WhatsApp terbuka di tab baru, muat ulang agar status & riwayat terbaru tampil.
document.getElementById('contactForm')?.addEventListener('submit', () => setTimeout(() => window.location.reload(), 1500));
</script>
@endpush
