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
                    <input type="search" id="q" name="q" value="{{ $keyword }}" maxlength="100" placeholder="Cari nama, kualitas, atau model HP" aria-label="Cari sparepart">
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
                <table class="history-table catalog-table">
                    <thead>
                        <tr>
                            <th scope="col" class="col-part">Sparepart</th>
                            <th scope="col">Kualitas</th>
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
                                <td class="col-part">
                                    <a class="cell-link" href="{{ $ws->route('sparepart.show', $part) }}" title="{{ $part->name }}">{!! str_replace('/', '/<wbr>', e($part->baseName())) !!}</a>
                                    @unless ($part->is_active) <span class="pill pill-neutral">Nonaktif</span> @endunless
                                    @if ($part->sku)<span class="cell-sub">{{ $part->sku }}</span>@endif
                                </td>
                                <td>@if ($part->variant)<span class="variant-tag">{{ $part->variant }}</span>@else<span class="muted">—</span>@endif</td>
                                <td class="nowrap">{{ $part->category->name }}</td>
                                @php($models = $part->deviceModels->map->label())
                                <td class="muted" @if ($models->count() > 3) title="{{ $models->join(', ') }}" @endif>
                                    {{ $models->take(3)->join(', ') ?: '—' }}@if ($models->count() > 3) <span class="cell-sub">+{{ $models->count() - 3 }} model lain</span>@endif
                                </td>
                                <td class="num nowrap">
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
