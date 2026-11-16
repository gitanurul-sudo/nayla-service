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

    <section class="customers-card">

        <form method="GET" action="{{ route('admin.pelanggan') }}" class="customers-toolbar" role="search">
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

            @if ($keyword !== '')
                <a href="{{ route('admin.pelanggan') }}" class="customer-btn ghost">Reset</a>
            @endif
        </form>

        @if ($customers->isEmpty())
            <div class="customers-empty">
                <div class="empty-icon">⌕</div>
                @if ($keyword !== '')
                    <h3>Pelanggan tidak ditemukan</h3>
                    <p>Tidak ada pelanggan yang cocok dengan “{{ $keyword }}”.</p>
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

                        <div class="customer-device">
                            <span class="field-label">ALAMAT</span>
                            <strong>{{ $customer->address ?: '—' }}</strong>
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
                @if ($keyword !== '')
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
