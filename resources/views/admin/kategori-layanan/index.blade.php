@extends('admin.kategori-layanan.layout')

@section('title', 'Kategori Layanan')

@section('content')

    <section class="customers-heading customers-heading-row">
        <div>
            <p class="eyebrow">KATALOG LAYANAN</p>
            <h2>Kategori Layanan</h2>
            <p class="customers-description">
                Kategori berlaku di seluruh cabang dan opsional pada pesanan. Kategori yang tidak dipakai
                lagi dinonaktifkan, tidak dihapus, agar riwayat pesanan tetap utuh.
            </p>
        </div>

        <a href="{{ route('admin.kategori-layanan.create') }}" class="customer-btn primary">
            <i data-lucide="plus"></i>
            <span>Tambah Kategori</span>
        </a>
    </section>

    <section class="customers-card">

        @if ($total === 0)
            <div class="customers-empty">
                <div class="empty-icon">⌕</div>
                <h3>Belum ada kategori layanan</h3>
                <p>Katalog boleh kosong. Tambahkan kategori secara bertahap bila diperlukan.</p>
            </div>
        @else
            <div class="customers-list">
                @foreach ($categories as $category)
                    <article class="customer-row customer-row-simple">
                        <div class="customer-identity">
                            <div class="customer-person">
                                <strong>{{ $category->name }}</strong>
                            </div>
                        </div>

                        <div class="customer-status">
                            @if ($category->is_active)
                                <span class="status-badge info">Aktif</span>
                            @else
                                <span class="status-badge warning">Nonaktif</span>
                            @endif
                        </div>

                        <div class="customer-actions">
                            <a href="{{ route('admin.kategori-layanan.edit', $category) }}" class="customer-btn small">Edit</a>

                            @if ($category->is_active)
                                <form method="POST" action="{{ route('admin.kategori-layanan.deactivate', $category) }}">
                                    @csrf
                                    @method('PATCH')
                                    <button type="submit" class="customer-btn ghost small">Nonaktifkan</button>
                                </form>
                            @else
                                <form method="POST" action="{{ route('admin.kategori-layanan.activate', $category) }}">
                                    @csrf
                                    @method('PATCH')
                                    <button type="submit" class="customer-btn ghost small">Aktifkan</button>
                                </form>
                            @endif
                        </div>
                    </article>
                @endforeach
            </div>
        @endif

        <div class="customers-footer">
            <span>
                @if ($categories->total() > 0)
                    Menampilkan {{ $categories->firstItem() }}–{{ $categories->lastItem() }} dari {{ $total }} kategori
                    ({{ $activeTotal }} aktif)
                @else
                    Menampilkan 0 kategori
                @endif
            </span>

            @if ($categories->hasPages())
                <nav class="customer-pagination" aria-label="Navigasi halaman kategori layanan">
                    @if ($categories->onFirstPage())
                        <span class="customer-btn small disabled" aria-disabled="true">Sebelumnya</span>
                    @else
                        <a href="{{ $categories->previousPageUrl() }}" class="customer-btn small" rel="prev">Sebelumnya</a>
                    @endif

                    <span class="page-info">Halaman {{ $categories->currentPage() }} dari {{ $categories->lastPage() }}</span>

                    @if ($categories->hasMorePages())
                        <a href="{{ $categories->nextPageUrl() }}" class="customer-btn small" rel="next">Berikutnya</a>
                    @else
                        <span class="customer-btn small disabled" aria-disabled="true">Berikutnya</span>
                    @endif
                </nav>
            @endif
        </div>

    </section>

@endsection
