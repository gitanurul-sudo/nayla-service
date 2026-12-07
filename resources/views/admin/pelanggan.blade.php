@extends('admin.pelanggan.layout')

@section('title', 'Pelanggan')

@section('content')

    <section class="page-head">
        <p>Profil pelanggan berlaku di seluruh cabang Nayla Service</p>
        <a href="{{ route('admin.pelanggan.create') }}" class="customer-btn primary">
            <i data-lucide="user-plus"></i>
            <span>Tambah Pelanggan</span>
        </a>
    </section>

    {{-- Statistik dari kontrak CustomerInsights (FR-ADM-CUS-02..05). Aktif/Repeat dihitung dari pesanan cabang ini. --}}
    @php($segments = ['' => ['Total Pelanggan', 'total', 'profil unik, semua cabang', 'users', 'info'], 'aktif' => ['Pelanggan Aktif', 'active', 'punya pesanan belum tuntas', 'activity', 'warning'], 'repeat' => ['Repeat Order', 'repeat', '≥2 pesanan selesai', 'repeat', 'success'], 'tidak_aktif' => ['Tidak Aktif', 'inactive', 'tanpa pesanan berjalan', 'moon', 'neutral']])
    <section class="customer-stats stats-row" aria-label="Statistik pelanggan">
        @foreach ($segments as $key => [$label, $stat, $hint, $icon, $tone])
            <a href="{{ route('admin.pelanggan', array_filter(['segmen' => $key, 'q' => $keyword])) }}"
               @class(['customer-stat-card', 'stat-filter', 'is-active' => $segment === $key])
               @if ($segment === $key) aria-current="true" @endif>
                <div class="stat-head"><span class="stat-label">{{ mb_strtoupper($label) }}</span><span class="stat-glyph tone-{{ $tone }}"><i data-lucide="{{ $icon }}"></i></span></div>
                <strong data-stat="{{ $stat }}">{{ $stats[$stat] }}</strong>
                <span>{{ $hint }}</span>
            </a>
        @endforeach
    </section>

    <section class="customers-card">

        <div class="table-toolbar">
            <form method="GET" action="{{ route('admin.pelanggan') }}" class="table-toolbar-form toolbar-grow" role="search">
                @if ($segment !== '')
                    <input type="hidden" name="segmen" value="{{ $segment }}">
                @endif
                <div class="toolbar-search">
                    <i data-lucide="search" aria-hidden="true"></i>
                    <input type="search" name="q" value="{{ $keyword }}" maxlength="100" placeholder="Cari nama atau nomor telepon" aria-label="Cari pelanggan" autocomplete="off">
                </div>
                <button type="submit" class="period-apply">Cari</button>
                @if ($keyword !== '' || $segment !== '')
                    <a href="{{ route('admin.pelanggan') }}" class="toolbar-reset">Reset</a>
                @endif
            </form>
        </div>

        @if ($customers->isEmpty())
            <div class="customers-empty">
                <div class="empty-icon">⌕</div>
                @if ($keyword !== '' || $segment !== '')
                    <h3>Pelanggan tidak ditemukan</h3>
                    <p>Tidak ada pelanggan yang cocok{{ $keyword !== '' ? ' dengan “'.$keyword.'”' : ' dengan filter ini' }}.</p>
                @else
                    <h3>Belum ada pelanggan</h3>
                    <p>Tambahkan pelanggan pertama untuk mulai mencatat servis.</p>
                @endif
            </div>
        @else
            <div class="history-table-wrap" style="padding: 0 16px">
                <table class="history-table">
                    <thead><tr><th scope="col">Pelanggan</th><th scope="col">Perangkat terakhir</th><th scope="col">Status terbaru</th><th scope="col" class="num">Total bayar bersih</th><th scope="col"><span class="sr-only">Aksi</span></th></tr></thead>
                    <tbody>
                        @foreach ($customers as $customer)
                            @php($info = $summaries[$customer->id] ?? null)
                            <tr>
                                <td>
                                    <div class="cell-person">
                                        <span class="customer-avatar">{{ $customer->initials() }}</span>
                                        <div><a class="cell-link" href="{{ route('admin.pelanggan.show', $customer) }}">{{ $customer->name }}</a><span class="cell-sub">{{ $customer->displayPhone() }}</span></div>
                                    </div>
                                </td>
                                <td data-last-device>{{ $info['device'] ?? '—' }}</td>
                                <td data-last-status>
                                    @if ($info['status'] ?? null)
                                        <span class="pill pill-{{ $info['status_tone'] ?? 'neutral' }}">{{ $info['status'] }}</span>
                                    @else
                                        <span class="muted">—</span>
                                    @endif
                                </td>
                                <td class="num" data-net-paid>Rp {{ number_format($info['net_paid'] ?? 0, 0, ',', '.') }}</td>
                                <td class="cell-action">
                                    <a href="{{ route('admin.pelanggan.show', $customer) }}" class="customer-btn ghost small">Detail</a>
                                    <a href="{{ route('admin.pelanggan.edit', $customer) }}" class="customer-btn small">Edit</a>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif

        <div class="customers-footer">
            <span>
                @if ($customers->total() > 0)
                    Menampilkan {{ $customers->firstItem() }}–{{ $customers->lastItem() }} dari {{ $customers->total() }} pelanggan
                @else
                    Menampilkan 0 pelanggan
                @endif
                @if ($keyword !== '' || $segment !== '')
                    (total terdaftar: {{ $total }})
                @endif
            </span>

            @if ($customers->hasPages())
                <nav class="customer-pagination" aria-label="Navigasi halaman pelanggan">
                    @if ($customers->onFirstPage())
                        <span class="customer-btn small disabled" aria-disabled="true">Sebelumnya</span>
                    @else
                        <a href="{{ $customers->previousPageUrl() }}" class="customer-btn small" rel="prev">Sebelumnya</a>
                    @endif

                    <span class="page-info">Halaman {{ $customers->currentPage() }} dari {{ $customers->lastPage() }}</span>

                    @if ($customers->hasMorePages())
                        <a href="{{ $customers->nextPageUrl() }}" class="customer-btn small" rel="next">Berikutnya</a>
                    @else
                        <span class="customer-btn small disabled" aria-disabled="true">Berikutnya</span>
                    @endif
                </nav>
            @endif
        </div>

    </section>

@endsection
