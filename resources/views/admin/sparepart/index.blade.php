@extends($ws->layout())

@section('title', 'Sparepart')
@section('heading', 'Sparepart')

@section('content')

    <section class="customers-heading customers-heading-row">
        <div>
            <p class="eyebrow">INVENTORI</p>
            <h2>Katalog Sparepart</h2>
            <p class="customers-description">
                Katalog dipakai bersama semua toko. Stok dihitung per cabang; stok cabang lain hanya bisa dilihat.
            </p>
        </div>
        <div style="display:flex;gap:8px">
            <a href="{{ $ws->route('pembelian') }}" class="customer-btn ghost"><i data-lucide="shopping-cart"></i><span>Pembelian</span></a>
            <a href="{{ $ws->route('supplier') }}" class="customer-btn ghost"><i data-lucide="truck"></i><span>Supplier</span></a>
            <a href="{{ $ws->route('retur-supplier') }}" class="customer-btn ghost"><i data-lucide="undo-2"></i><span>Retur Supplier</span></a>
            <a href="{{ $ws->route('transfer-stok') }}" class="customer-btn ghost"><i data-lucide="arrow-left-right"></i><span>Transfer Stok</span></a>
            <a href="{{ $ws->route('master-sparepart') }}" class="customer-btn ghost"><i data-lucide="tags"></i><span>Kategori & Model HP</span></a>
            <a href="{{ $ws->route('sparepart.import') }}" class="customer-btn ghost" data-import-link><i data-lucide="file-spreadsheet"></i><span>Import Excel</span></a>
            <a href="{{ $ws->route('sparepart.create') }}" class="customer-btn primary"><i data-lucide="plus"></i><span>Tambah Sparepart</span></a>
        </div>
    </section>

    <section class="customers-card">
        <form method="GET" action="{{ $ws->route('sparepart') }}" class="lookup-form" style="padding:16px;flex-wrap:wrap">
            <div class="form-field">
                <label for="q">Cari</label>
                <input type="search" id="q" name="q" value="{{ $keyword }}" maxlength="100" placeholder="Nama atau kode">
            </div>
            <div class="form-field">
                <label for="kategori">Kategori</label>
                <select id="kategori" name="kategori">
                    <option value="">Semua</option>
                    @foreach ($categories as $category)
                        <option value="{{ $category->id }}" @selected($categoryId === $category->id)>{{ $category->name }}</option>
                    @endforeach
                </select>
            </div>
            <div class="form-field">
                <label for="model">Model HP</label>
                <select id="model" name="model">
                    <option value="">Semua</option>
                    @foreach ($deviceModels as $model)
                        <option value="{{ $model->id }}" @selected($deviceModelId === $model->id)>{{ $model->label() }}</option>
                    @endforeach
                </select>
            </div>
            <label class="check-field">
                <input type="checkbox" name="menipis" value="1" @checked($onlyLow)> <span>Stok habis/menipis di cabang ini</span>
            </label>
            <button type="submit" class="customer-btn">Terapkan</button>
        </form>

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
                            <th scope="col">Stok cabang ini</th>
                            <th scope="col">Cabang lain</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($parts as $part)
                            @php($mine = $part->branchBalance?->available ?? 0)
                            <tr>
                                <td>
                                    <a href="{{ $ws->route('sparepart.show', $part) }}">{{ $part->name }}</a>
                                    @if ($part->sku)<br><small>{{ $part->sku }}</small>@endif
                                    @unless ($part->is_active)<br><small>(nonaktif)</small>@endunless
                                </td>
                                <td>{{ $part->category->name }}</td>
                                <td>{{ $part->deviceModels->map->label()->join(', ') ?: '—' }}</td>
                                <td>
                                    <strong>{{ $mine }}</strong> pcs
                                    @if ($mine === 0)<br><small class="field-error">Habis</small>
                                    @elseif ($mine <= $part->min_stock)<br><small class="field-error">Menipis (min {{ $part->min_stock }})</small>
                                    @endif
                                </td>
                                <td>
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
