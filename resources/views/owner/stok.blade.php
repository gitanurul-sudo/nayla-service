{{-- Stok sparepart semua cabang untuk Owner (Slice 12A). Baca saja. --}}
@extends('owner.layout')

@php
    use App\Modules\Payments\Models\Payment;
    use App\Modules\Reports\Queries\OwnerStock;

    $rp = fn (?int $value) => $value === null ? '—' : Payment::rupiah($value);
    $pill = [
        'habis' => ['is-danger', 'Habis'],
        'menipis' => ['is-warning', 'Menipis'],
        'segera' => ['is-gold', 'Segera habis'],
        'aman' => ['is-success', 'Aman'],
    ];
    $count = fn (string $status) => count(array_filter($allRows, fn ($r) => $r['worst'] === $status));
    $shoppingTotal = array_sum(array_column($shopping, 'total_cost'));
@endphp

@section('title', 'Stok Sparepart')
@section('heading', 'Stok Sparepart')

@section('content')

    <header class="owner-head">
        <div>
            <span class="owner-kicker">SEMUA CABANG · BACA SAJA</span>
            <h2>Stok Sparepart</h2>
            <p>Lihat stok tiap toko tanpa perlu tanya karyawan. Perkiraan habis dihitung dari pemakaian {{ OwnerStock::USAGE_DAYS }} hari terakhir.</p>
        </div>
        <div class="owner-actions">
            <a href="{{ route('owner.stok.ekspor') }}" class="customer-btn">
                <i data-lucide="download"></i>
                <span>Ekspor daftar belanja</span>
            </a>
        </div>
    </header>

    <section class="owner-kpis" aria-label="Ringkasan stok">
        <article class="owner-kpi is-primary">
            <span class="owner-kpi-label"><i data-lucide="shopping-cart"></i> PERKIRAAN BELANJA</span>
            <strong data-shopping-total>{{ $rp($shoppingTotal) }}</strong>
            <small>Semua cabang · pakai harga modal terakhir</small>
        </article>
        <article class="owner-kpi">
            <span class="owner-kpi-label"><i data-lucide="circle-x"></i> HABIS</span>
            <strong data-count="habis">{{ $count('habis') }}</strong>
            <small>sparepart, minimal di 1 cabang</small>
        </article>
        <article class="owner-kpi">
            <span class="owner-kpi-label"><i data-lucide="triangle-alert"></i> MENIPIS</span>
            <strong data-count="menipis">{{ $count('menipis') }}</strong>
            <small>stok ≤ batas minimum</small>
        </article>
        <article class="owner-kpi">
            <span class="owner-kpi-label"><i data-lucide="hourglass"></i> SEGERA HABIS</span>
            <strong data-count="segera">{{ $count('segera') }}</strong>
            <small>perkiraan habis ≤ {{ OwnerStock::SOON_DAYS }} hari</small>
        </article>
    </section>

    {{-- Daftar belanja per cabang --}}
    <section aria-labelledby="shopping-title">
        <div class="section-caption">
            <span id="shopping-title">DAFTAR BELANJA PER CABANG</span>
            <span class="section-caption-meta">Saran beli = isi sampai 2× stok minimum atau pemakaian {{ OwnerStock::USAGE_DAYS }} hari</span>
        </div>
        <div class="shopping-grid">
            @foreach ($branches as $branch)
                @php($list = $shopping[$branch->id] ?? null)
                <article class="owner-panel shopping-card" data-shopping="{{ $branch->code }}">
                    <header class="shopping-head">
                        <span class="branch-code">{{ $branch->code }}</span>
                        <div>
                            <strong>{{ preg_replace('/^Nayla Service\s*[–-]\s*/u', '', $branch->name) ?: $branch->name }}</strong>
                            <span>{{ $list ? count($list['items']).' item' : 'Stok aman' }}</span>
                        </div>
                        @if ($list)
                            <b class="shopping-cost">{{ $rp($list['total_cost']) }}</b>
                        @endif
                    </header>
                    <a href="{{ route('owner.toko.pembelian.create', ['branch' => $branch->code]) }}" class="shopping-manage" data-manage-store="{{ $branch->code }}">
                        <i data-lucide="plus"></i> Catat barang datang · {{ $branch->code }}
                    </a>
                    @if ($list)
                        <ul class="shopping-items">
                            @foreach ($list['items'] as $item)
                                <li data-shopping-item="{{ $item['part']->id }}">
                                    <div>
                                        <a href="{{ route('owner.stok.part', $item['part']) }}">{{ $item['part']->name }}</a>
                                        <small>Stok {{ $item['available'] }} · min {{ $item['min_stock'] }}@if ($item['days_left'] !== null) · ±{{ $item['days_left'] }} hari @endif</small>
                                    </div>
                                    <div class="shopping-qty">
                                        <span class="pill no-dot {{ $pill[$item['status']][0] }}">{{ $pill[$item['status']][1] }}</span>
                                        <b data-suggest>Beli {{ $item['suggest'] }}</b>
                                    </div>
                                </li>
                            @endforeach
                        </ul>
                        @if ($list['unknown_cost'] > 0)
                            <p class="owner-note">{{ $list['unknown_cost'] }} item belum punya harga modal, tidak ikut dihitung.</p>
                        @endif
                    @else
                        <p class="shopping-empty"><i data-lucide="circle-check"></i> Tidak ada yang perlu dibeli.</p>
                    @endif
                </article>
            @endforeach
        </div>
    </section>

    {{-- Tabel stok semua cabang --}}
    <section class="owner-panel" aria-labelledby="stock-table-title">
        <div class="owner-panel-head">
            <h3 id="stock-table-title">Stok per cabang</h3>
            <span class="owner-meta">{{ count($rows) }} dari {{ count($allRows) }} sparepart</span>
        </div>

        <form method="GET" action="{{ route('owner.stok') }}" class="owner-filters stock-filters">
            <label>
                <span>Tampilkan</span>
                <select name="status">
                    @foreach ($statuses as $value => $label)
                        <option value="{{ $value }}" @selected($filters['status'] === $value)>{{ $label }}</option>
                    @endforeach
                </select>
            </label>
            <label>
                <span>Kategori</span>
                <select name="kategori">
                    <option value="">Semua kategori</option>
                    @foreach ($categories as $category)
                        <option value="{{ $category }}" @selected($filters['kategori'] === $category)>{{ $category }}</option>
                    @endforeach
                </select>
            </label>
            <label class="stock-search">
                <span>Cari</span>
                <input type="search" name="cari" value="{{ $filters['cari'] }}" placeholder="Nama sparepart / SKU" maxlength="100">
            </label>
            <button type="submit" class="customer-btn small">Terapkan</button>
        </form>

        <div class="owner-table-wrap">
            <table class="owner-table stock-table" data-stock-table>
                <thead>
                    <tr>
                        <th scope="col">Sparepart</th>
                        <th scope="col">Min</th>
                        @foreach ($branches as $branch)
                            <th scope="col">{{ $branch->code }}</th>
                        @endforeach
                        <th scope="col">Total</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($rows as $row)
                        <tr data-stock-row="{{ $row['part']->id }}">
                            <th scope="row">
                                <a href="{{ route('owner.stok.part', $row['part']) }}">{{ $row['part']->name }}</a>
                                <span class="cell-sub">{{ $row['category'] }}@if ($row['part']->sku) · {{ $row['part']->sku }}@endif</span>
                            </th>
                            <td>{{ $row['min_stock'] }}</td>
                            @foreach ($branches as $branch)
                                @php($cell = $row['cells'][$branch->id])
                                <td data-cell="{{ $branch->code }}" data-status="{{ $cell['status'] }}">
                                    <div class="stock-cell is-{{ $cell['status'] }}">
                                        <strong>{{ $cell['available'] }}</strong>
                                        @if ($cell['status'] !== 'aman')
                                            <span class="pill no-dot {{ $pill[$cell['status']][0] }}">{{ $pill[$cell['status']][1] }}</span>
                                        @endif
                                        @if ($cell['available'] > 0)
                                            <small>{{ $cell['days_left'] !== null ? '±'.$cell['days_left'].' hari' : 'belum terpakai' }}</small>
                                        @endif
                                    </div>
                                </td>
                            @endforeach
                            <td><strong>{{ $row['total'] }}</strong></td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="{{ 3 + $branches->count() }}" class="table-empty">
                                {{ count($allRows) === 0 ? 'Belum ada sparepart. Admin menambah sparepart dari menu Sparepart.' : 'Tidak ada sparepart yang cocok dengan filter.' }}
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        <p class="owner-note">Stok minimum satu angka untuk semua cabang, diatur Admin di menu Sparepart. "±N hari" = stok ÷ rata-rata pemakaian per hari ({{ OwnerStock::USAGE_DAYS }} hari terakhir, setelah dikurangi pengembalian).</p>
    </section>

@endsection
