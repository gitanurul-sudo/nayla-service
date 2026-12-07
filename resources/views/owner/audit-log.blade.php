{{-- Audit Log semua cabang untuk Owner (Slice 10A). Baca saja. --}}
@extends('owner.layout')

@php($tz = config('orders.number_timezone'))

@section('title', 'Audit Log')
@section('heading', 'Audit Log')

@section('content')

    <header class="owner-head">
        <div>
            <p>Siapa melakukan apa, kapan, dan di toko mana. Akun toko dipakai bersama, jadi "akun" berarti toko, bukan orang. Isi rahasia (PIN/pola, password) tidak pernah dicatat.</p>
        </div>
    </header>

    <section class="owner-panel">
        <div class="owner-panel-head">
            <h3>Aktivitas</h3>
            <span class="owner-meta">{{ $logs->total() }} catatan</span>
        </div>
        <div class="table-toolbar">
            <form method="GET" action="{{ route('owner.audit') }}" class="table-toolbar-form" role="search">
                <select id="cabang" name="cabang" class="toolbar-select" aria-label="Toko">
                    <option value="">Semua toko</option>
                    @foreach ($branches as $branch)
                        <option value="{{ $branch->code }}" @selected($filters['cabang'] === $branch->code)>{{ $branch->code }} · {{ preg_replace('/^Nayla Service\s*[–-]\s*/u', '', $branch->name) ?: $branch->name }}</option>
                    @endforeach
                </select>
                <select id="jenis" name="jenis" class="toolbar-select" aria-label="Jenis aktivitas">
                    <option value="">Semua jenis</option>
                    @foreach ($groups as $key => $label)
                        <option value="{{ $key }}" @selected($filters['jenis'] === $key)>{{ $label }}</option>
                    @endforeach
                </select>
                <label class="toolbar-label" for="dari">Dari</label>
                <input type="date" id="dari" name="dari" value="{{ $filters['dari'] }}" class="toolbar-select toolbar-date">
                <label class="toolbar-label" for="sampai">sampai</label>
                <input type="date" id="sampai" name="sampai" value="{{ $filters['sampai'] }}" class="toolbar-select toolbar-date">
                <button type="submit" class="period-apply">Terapkan</button>
                @if (array_filter($filters))
                    <a href="{{ route('owner.audit') }}" class="toolbar-reset">Reset</a>
                @endif
            </form>
        </div>
        @if ($logs->isEmpty())
            <div class="owner-empty">
                <i data-lucide="inbox"></i>
                <p>Belum ada catatan untuk filter ini.</p>
            </div>
        @else
            <div class="owner-table-wrap">
                <table class="owner-table is-text">
                    <thead><tr><th>Waktu</th><th>Toko</th><th>Aktivitas</th><th>Pesanan</th><th>Akun</th></tr></thead>
                    <tbody>
                        @foreach ($logs as $log)
                            @php($at = $log->created_at->copy()->setTimezone($tz)->locale('id'))
                            <tr>
                                <td class="audit-time">{{ $at->translatedFormat('j M Y') }}<small>{{ $at->format('H:i:s') }} WIB</small></td>
                                <td>
                                    @php($code = $branches->firstWhere('id', $log->branch_id)?->code)
                                    @if ($code)<span class="pill is-gold no-dot">{{ $code }}</span>@else<span class="pill is-muted no-dot">Pusat</span>@endif
                                </td>
                                <td data-audit-action="{{ $log->action }}">{{ \App\Support\Audit\AuditActions::label($log->action) }}</td>
                                <td>
                                    @php($logBranch = $branches->firstWhere('id', $log->branch_id))
                                    @if ($log->subject_type === 'order' && isset($orders[$log->subject_id]) && $logBranch)
                                        <a href="{{ route('owner.layanan.nota', [$logBranch, $log->subject_id]) }}" class="cell-link">{{ $orders[$log->subject_id] }}</a>
                                    @else
                                        {{ $log->subject_type === 'order' ? ($orders[$log->subject_id] ?? '—') : '—' }}
                                    @endif
                                </td>
                                <td>{{ $users[$log->user_id] ?? 'Sistem' }}@if ($log->user_role)<span class="cell-sub">{{ ucfirst($log->user_role) }}</span>@endif</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
            @if ($logs->hasPages())
                <nav class="owner-pagination" aria-label="Navigasi audit log">
                    <span>Halaman {{ $logs->currentPage() }} dari {{ $logs->lastPage() }}</span>
                    <span class="owner-actions">
                        @unless ($logs->onFirstPage())<a href="{{ $logs->previousPageUrl() }}" class="customer-btn small" rel="prev">Sebelumnya</a>@endunless
                        @if ($logs->hasMorePages())<a href="{{ $logs->nextPageUrl() }}" class="customer-btn small" rel="next">Berikutnya</a>@endif
                    </span>
                </nav>
            @endif
        @endif
    </section>

@endsection
