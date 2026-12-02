{{-- Audit Log semua cabang untuk Owner (Slice 10A). Baca saja. --}}
@extends('owner.layout')

@php($tz = config('orders.number_timezone'))

@section('title', 'Audit Log')
@section('heading', 'Audit Log')

@section('content')

    <section class="customers-heading">
        <p class="eyebrow">JEJAK AKTIVITAS SEMUA CABANG</p>
        <h2>Audit Log</h2>
        <p class="customers-description">Siapa melakukan apa dan kapan, di cabang mana. Akun toko dipakai bersama, jadi "akun" = toko, bukan orang. Isi rahasia (PIN/pola) tidak pernah dicatat.</p>
    </section>

    <section class="customers-card customer-form-card">
        <form method="GET" action="{{ route('owner.audit') }}" class="lookup-form" style="flex-wrap:wrap">
            <div class="form-field">
                <label for="cabang">Cabang</label>
                <select id="cabang" name="cabang">
                    <option value="">Semua</option>
                    @foreach ($branches as $branch)
                        <option value="{{ $branch->code }}" @selected($filters['cabang'] === $branch->code)>{{ $branch->code }} · {{ $branch->name }}</option>
                    @endforeach
                </select>
            </div>
            <div class="form-field">
                <label for="jenis">Jenis</label>
                <select id="jenis" name="jenis">
                    <option value="">Semua</option>
                    @foreach ($groups as $key => $label)
                        <option value="{{ $key }}" @selected($filters['jenis'] === $key)>{{ $label }}</option>
                    @endforeach
                </select>
            </div>
            <div class="form-field">
                <label for="dari">Dari tanggal</label>
                <input type="date" id="dari" name="dari" value="{{ $filters['dari'] }}">
            </div>
            <div class="form-field">
                <label for="sampai">Sampai tanggal</label>
                <input type="date" id="sampai" name="sampai" value="{{ $filters['sampai'] }}">
            </div>
            <button type="submit" class="customer-btn">Terapkan</button>
            @if (array_filter($filters))
                <a href="{{ route('owner.audit') }}" class="customer-btn ghost">Reset</a>
            @endif
        </form>
    </section>

    <section class="customers-card">
        @if ($logs->isEmpty())
            <p class="customers-description">Belum ada catatan.</p>
        @else
            <table class="history-table">
                <thead><tr><th>Waktu</th><th>Cabang</th><th>Aksi</th><th>Pesanan</th><th>Akun</th></tr></thead>
                <tbody>
                    @foreach ($logs as $log)
                        <tr>
                            <td>{{ $log->created_at->copy()->setTimezone($tz)->locale('id')->translatedFormat('j M Y, H:i:s') }}</td>
                            <td>{{ $branches->firstWhere('id', $log->branch_id)?->code ?? '—' }}</td>
                            <td data-audit-action="{{ $log->action }}">{{ \App\Support\Audit\AuditActions::label($log->action) }}</td>
                            <td>{{ $log->subject_type === 'order' ? ($orders[$log->subject_id] ?? '—') : '—' }}</td>
                            <td>{{ $users[$log->user_id] ?? 'Sistem' }}{{ $log->user_role ? ' ('.$log->user_role.')' : '' }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
            @if ($logs->hasPages())
                <nav class="customer-pagination" aria-label="Navigasi audit log" style="margin-top:12px">
                    @unless ($logs->onFirstPage())<a href="{{ $logs->previousPageUrl() }}" class="customer-btn small" rel="prev">Sebelumnya</a>@endunless
                    <span class="page-info">Halaman {{ $logs->currentPage() }} dari {{ $logs->lastPage() }}</span>
                    @if ($logs->hasMorePages())<a href="{{ $logs->nextPageUrl() }}" class="customer-btn small" rel="next">Berikutnya</a>@endif
                </nav>
            @endif
        @endif
    </section>

@endsection
