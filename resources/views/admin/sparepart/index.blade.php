@extends($ws->layout())

@section('title', 'Sparepart')
@section('heading', 'Sparepart')

@section('content')

    @include('admin.sparepart._tabs')

    <section class="page-head">
        <p>Katalog dipakai bersama semua toko. Stok dihitung per cabang; stok cabang lain hanya bisa dilihat.</p>
        <a href="{{ $ws->route('sparepart.create') }}" class="customer-btn primary"><i data-lucide="plus"></i><span>Tambah Sparepart</span></a>
    </section>

    <section class="customers-card">
        <div class="table-toolbar">
            <form method="GET" action="{{ $ws->route('sparepart') }}" class="table-toolbar-form toolbar-grow" role="search">
                <div class="toolbar-search">
                    <i data-lucide="search" aria-hidden="true"></i>
                    <input type="search" id="q" name="q" value="{{ $keyword }}" maxlength="100" placeholder="Cari nama atau kode" aria-label="Cari sparepart">
                </div>
                <select id="kategori" name="kategori" class="toolbar-select" aria-label="Kategori">
                    <option value="">Semua kategori</option>
                    @foreach ($categories as $category)
                        <option value="{{ $category->id }}" @selected($categoryId === $category->id)>{{ $category->name }}</option>
                    @endforeach
                </select>
                <select id="model" name="model" class="toolbar-select" aria-label="Model HP">
                    <option value="">Semua model HP</option>
                    @foreach ($deviceModels as $model)
                        <option value="{{ $model->id }}" @selected($deviceModelId === $model->id)>{{ $model->label() }}</option>
                    @endforeach
                </select>
                <label class="toolbar-check">
                    <input type="checkbox" name="menipis" value="1" @checked($onlyLow)> <span>Habis/menipis</span>
                </label>
                <button type="submit" class="period-apply">Terapkan</button>
                @if ($keyword !== '' || $categoryId || $deviceModelId || $onlyLow)
                    <a href="{{ $ws->route('sparepart') }}" class="toolbar-reset">Reset</a>
                @endif
            </form>
        </div>

        @if ($parts->isEmpty())
            <div class="customers-empty"><p>{{ $keyword !== '' || $categoryId || $deviceModelId || $onlyLow ? 'Tidak ada sparepart yang cocok.' : 'Katalog masih kosong. Tambah sparepart pertama.' }}</p></div>
        @else
            <div class="history-table-wrap" style="padding:0 16px">
                <table class="history-table">
                    <thead>
                        <tr>
                            <th scope="col">Sparepart</th>
                            <th scope="col">Kategori</th>
                            <th scope="col">Model HP</th>
                            <th scope="col" class="num">Stok cabang ini</th>
                            <th scope="col">Cabang lain</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($parts as $part)
                            @php($mine = $part->branchBalance?->available ?? 0)
                            <tr>
                                <td>
                                    <a class="cell-link" href="{{ $ws->route('sparepart.show', $part) }}">{{ $part->name }}</a>
                                    @unless ($part->is_active) <span class="pill pill-neutral">Nonaktif</span> @endunless
                                    @if ($part->sku)<span class="cell-sub">{{ $part->sku }}</span>@endif
                                </td>
                                <td>{{ $part->category->name }}</td>
                                <td class="muted">{{ $part->deviceModels->map->label()->join(', ') ?: '—' }}</td>
                                <td class="num">
                                    <strong>{{ $mine }}</strong> pcs
                                    @if ($mine === 0)<span class="cell-sub"><span class="pill pill-danger">Habis</span></span>
                                    @elseif ($mine <= $part->min_stock)<span class="cell-sub"><span class="pill pill-warning">Menipis · min {{ $part->min_stock }}</span></span>
                                    @endif
                                </td>
                                <td class="muted">
                                    @foreach ($stockByBranch->get($part->id, collect())->where('branch_id', '!=', $branchId) as $row)
                                        <span title="{{ $row['name'] }}">{{ $row['code'] }}: {{ $row['available'] }}</span>@unless ($loop->last) · @endunless
                                    @endforeach
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif

        <div class="customers-footer">
            <span>{{ $parts->total() }} sparepart</span>
            @if ($parts->hasPages())
                <nav class="customer-pagination" aria-label="Navigasi halaman sparepart">
                    @unless ($parts->onFirstPage())<a href="{{ $parts->previousPageUrl() }}" class="customer-btn small" rel="prev">Sebelumnya</a>@endunless
                    <span class="page-info">Halaman {{ $parts->currentPage() }} dari {{ $parts->lastPage() }}</span>
                    @if ($parts->hasMorePages())<a href="{{ $parts->nextPageUrl() }}" class="customer-btn small" rel="next">Berikutnya</a>@endif
                </nav>
            @endif
        </div>
    </section>

@endsection
