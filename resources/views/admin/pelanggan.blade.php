@extends('admin.pelanggan.layout')

@section('title', 'Pelanggan')

@section('content')

    <section class="customers-heading customers-heading-row">
        <div>
            <p class="eyebrow">DATABASE PELANGGAN</p>
            <h2>Pelanggan</h2>
            <p class="customers-description">
                Profil pelanggan berlaku di seluruh cabang Nayla Service.
            </p>
        </div>

        <a href="{{ route('admin.pelanggan.create') }}" class="customer-btn primary">
            <i data-lucide="user-plus"></i>
            <span>Tambah Pelanggan</span>
        </a>
    </section>

    {{-- Statistik dari kontrak CustomerInsights (FR-ADM-CUS-02..05). Aktif/Repeat dihitung dari pesanan cabang ini. --}}
    @php($segments = ['' => ['Total Pelanggan', 'total', 'profil unik, semua cabang'], 'aktif' => ['Pelanggan Aktif', 'active', 'punya pesanan belum tuntas'], 'repeat' => ['Repeat Order', 'repeat', '≥2 pesanan selesai'], 'tidak_aktif' => ['Tidak Aktif', 'inactive', 'tanpa pesanan berjalan']])
    <section class="customer-stats stats-row" aria-label="Statistik pelanggan">
        @foreach ($segments as $key => [$label, $stat, $hint])
            <a href="{{ route('admin.pelanggan', array_filter(['segmen' => $key, 'q' => $keyword])) }}"
               @class(['customer-stat-card', 'active' => $segment === $key]) style="text-decoration:none;color:inherit;{{ $segment === $key ? 'outline:2px solid currentColor' : '' }}"
               @if ($segment === $key) aria-current="true" @endif>
                <span class="stat-label">{{ mb_strtoupper($label) }}</span>
                <strong data-stat="{{ $stat }}">{{ $stats[$stat] }}</strong>
                <span>{{ $hint }}</span>
            </a>
        @endforeach
    </section>

    <section class="customers-card">

        <form method="GET" action="{{ route('admin.pelanggan') }}" class="customers-toolbar" role="search">
            @if ($segment !== '')
                <input type="hidden" name="segmen" value="{{ $segment }}">
            @endif
            <div class="customer-search">
                <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none"
                     stroke="currentColor" stroke-width="1.8" aria-hidden="true">
                    <circle cx="11" cy="11" r="7"></circle>
                    <path d="m20 20-4-4"></path>
                </svg>
                <input type="search"
                       name="q"
                       value="{{ $keyword }}"
                       maxlength="100"
                       placeholder="Cari nama atau nomor telepon..."
                       aria-label="Cari pelanggan"
                       autocomplete="off">
            </div>

            <button type="submit" class="customer-btn">Cari</button>

            @if ($keyword !== '' || $segment !== '')
                <a href="{{ route('admin.pelanggan') }}" class="customer-btn ghost">Reset</a>
            @endif
        </form>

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
            <div class="customers-list">
                @foreach ($customers as $customer)
                    <article class="customer-row customer-row-simple">
                        <div class="customer-identity">
                            <span class="customer-avatar">{{ $customer->initials() }}</span>
                            <div class="customer-person">
                                <strong>{{ $customer->name }}</strong>
                                <span>{{ $customer->displayPhone() }}</span>
                            </div>
                        </div>

                        @php($info = $summaries[$customer->id] ?? null)
                        <div class="customer-device">
                            <span class="field-label">PERANGKAT TERAKHIR</span>
                            <strong data-last-device>{{ $info['device'] ?? '—' }}</strong>
                        </div>

                        <div class="customer-device">
                            <span class="field-label">STATUS TERBARU</span>
                            <strong data-last-status>{{ $info['status'] ?? '—' }}</strong>
                        </div>

                        <div class="customer-device">
                            <span class="field-label">TOTAL BAYAR BERSIH</span>
                            <strong data-net-paid>Rp {{ number_format($info['net_paid'] ?? 0, 0, ',', '.') }}</strong>
                        </div>

                        <div class="customer-actions">
                            <a href="{{ route('admin.pelanggan.show', $customer) }}" class="customer-btn ghost small">Detail</a>
                            <a href="{{ route('admin.pelanggan.edit', $customer) }}" class="customer-btn small">Edit</a>
                        </div>
                    </article>
                @endforeach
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
