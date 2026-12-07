@extends('admin.pesanan.layout')

@php($tz = config('orders.number_timezone'))

@section('title', 'Audit Log')
@section('heading', 'Audit Log')

@section('content')

    <section class="page-head">
        <p>Siapa melakukan apa dan kapan. Baca saja, tidak bisa diubah atau dihapus. Isi rahasia (PIN/pola) tidak pernah dicatat.</p>
    </section>

    <section class="customers-card">
        <div class="table-toolbar">
            <form method="GET" action="{{ route('admin.audit') }}" class="table-toolbar-form" role="search">
                <select id="jenis" name="jenis" class="toolbar-select" aria-label="Jenis">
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
                    <a href="{{ route('admin.audit') }}" class="toolbar-reset">Reset</a>
                @endif
            </form>
        </div>
        @if ($logs->isEmpty())
            <div class="customers-empty"><p>Belum ada catatan.</p></div>
        @else
            <div class="history-table-wrap" style="padding: 0 16px">
            <table class="history-table">
                <thead><tr><th>Waktu</th><th>Aksi</th><th>Pesanan</th><th>Akun</th></tr></thead>
                <tbody>
                    @foreach ($logs as $log)
                        <tr>
                            <td>{{ $log->created_at->copy()->setTimezone($tz)->locale('id')->translatedFormat('j M Y, H:i:s') }}</td>
                            <td data-audit-action="{{ $log->action }}">{{ \App\Support\Audit\AuditActions::label($log->action) }}</td>
                            <td>
                                @if ($log->subject_type === 'order' && $orders->has($log->subject_id))
                                    <a href="{{ route('admin.pesanan.show', $log->subject_id) }}">{{ $orders[$log->subject_id] }}</a>
                                @else
                                    —
                                @endif
                            </td>
                            <td>{{ $users[$log->user_id] ?? 'Sistem' }}{{ $log->user_role ? ' ('.$log->user_role.')' : '' }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
            </div>
            @if ($logs->hasPages())
                <nav class="customer-pagination" aria-label="Navigasi audit log" style="margin:12px 16px">
                    @unless ($logs->onFirstPage())<a href="{{ $logs->previousPageUrl() }}" class="customer-btn small" rel="prev">Sebelumnya</a>@endunless
                    <span class="page-info">Halaman {{ $logs->currentPage() }} dari {{ $logs->lastPage() }}</span>
                    @if ($logs->hasMorePages())<a href="{{ $logs->nextPageUrl() }}" class="customer-btn small" rel="next">Berikutnya</a>@endif
                </nav>
            @endif
        @endif
    </section>

@endsection
