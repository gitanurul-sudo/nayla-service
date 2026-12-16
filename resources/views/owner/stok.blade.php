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
        'kosong' => ['', 'Belum distok'],
    ];
    $count = fn (string $status) => (int) ($counts[$status] ?? 0);
    $shoppingTotal = array_sum(array_column($shopping, 'total_cost'));
    // Nama toko pendek: "Nayla Service – Cabang ITC" → "ITC".
    $shortName = fn ($branch) => trim(preg_replace(['/^Nayla Service\s*[–-]\s*/u', '/^Cabang\s+/iu'], '', $branch->name)) ?: $branch->code;
    $statusLink = fn (string $status) => route('owner.stok', array_filter(['status' => $status, 'kategori' => $filters['kategori'], 'cari' => $filters['cari']])).'#stok-tabel';
    $chips = [
        'perlu' => $count('habis') + $count('menipis') + $count('segera'),
        'habis' => $count('habis'), 'menipis' => $count('menipis'), 'segera' => $count('segera'),
        'semua' => count($allRows),
    ];
@endphp

@section('title', 'Stok Sparepart')
@section('heading', 'Stok Sparepart')

@section('content')

    @include('owner._tabs', ['group' => 'stok'])

    <header class="owner-head">
        <div>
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
        {{-- Kartu bisa diklik: langsung ke tabel stok per toko dengan filter itu. --}}
        <a href="#daftar-belanja" class="owner-kpi is-primary is-link" data-kpi-link="belanja">
            <span class="owner-kpi-label"><i data-lucide="shopping-cart"></i> PERKIRAAN BELANJA</span>
            <strong data-shopping-total>{{ $rp($shoppingTotal) }}</strong>
            <small>Semua toko · lihat daftar →</small>
        </a>
        <a href="{{ $statusLink('habis') }}" @class(['owner-kpi', 'is-link', 'is-selected' => $filters['status'] === 'habis']) data-kpi-link="habis">
            <span class="owner-kpi-label"><i data-lucide="circle-x"></i> HABIS</span>
            <strong data-count="habis">{{ $count('habis') }}</strong>
            <small>pernah distok, sekarang 0 · lihat →</small>
        </a>
        <a href="{{ $statusLink('menipis') }}" @class(['owner-kpi', 'is-link', 'is-selected' => $filters['status'] === 'menipis']) data-kpi-link="menipis">
            <span class="owner-kpi-label"><i data-lucide="triangle-alert"></i> MENIPIS</span>
            <strong data-count="menipis">{{ $count('menipis') }}</strong>
            <small>stok ≤ batas minimum · lihat →</small>
        </a>
        <a href="{{ $statusLink('segera') }}" @class(['owner-kpi', 'is-link', 'is-selected' => $filters['status'] === 'segera']) data-kpi-link="segera">
            <span class="owner-kpi-label"><i data-lucide="hourglass"></i> SEGERA HABIS</span>
            <strong data-count="segera">{{ $count('segera') }}</strong>
            <small>perkiraan habis ≤ {{ OwnerStock::SOON_DAYS }} hari · lihat →</small>
        </a>
    </section>

    {{-- Daftar belanja per cabang --}}
    <section aria-labelledby="shopping-title" id="daftar-belanja">
        <div class="section-caption">
            <span id="shopping-title">DAFTAR BELANJA PER TOKO</span>
            <span class="section-caption-meta">Saran beli = isi sampai 2× stok minimum atau pemakaian {{ OwnerStock::USAGE_DAYS }} hari</span>
        </div>
        <div class="shopping-grid">
            @foreach ($branches as $branch)
                @php($list = $shopping[$branch->id] ?? null)
                <article class="owner-panel shopping-card" data-shopping="{{ $branch->code }}">
                    <header class="shopping-head">
                        <span class="branch-code">{{ $branch->code }}</span>
                        <div>
                            <strong>Toko {{ $shortName($branch) }}</strong>
                            <span>{{ $list ? count($list['items']).' item' : 'Stok aman' }}</span>
                        </div>
                        @if ($list)
                            <b class="shopping-cost">{{ $rp($list['total_cost']) }}</b>
                        @endif
                    </header>
                    <a href="{{ route('owner.toko.pembelian.create', ['branch' => $branch->code]) }}" class="shopping-manage" data-manage-store="{{ $branch->code }}">
                        <i data-lucide="package-plus"></i> Catat stok masuk · {{ $branch->code }}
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
                                        <b data-suggest>Saran beli {{ $item['suggest'] }} pcs</b>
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

    {{-- Tabel stok semua toko: satu kolom per toko, angka = stok tersedia di toko itu. --}}
    <section class="owner-panel" aria-labelledby="stock-table-title" id="stok-tabel">
        <div class="owner-panel-head">
            <div>
                <h3 id="stock-table-title">Stok per toko</h3>
                <p class="owner-meta stock-explain">Angka di kolom toko = <strong>sisa stok</strong> di toko itu. Klik nama barang untuk detail dan riwayat harga modal.</p>
            </div>
            <span class="owner-meta">{{ $filteredCount }} dari {{ count($allRows) }} sparepart</span>
        </div>

        <nav class="stock-status-chips" aria-label="Tampilkan">
            @foreach ($statuses as $value => $label)
                <a href="{{ $statusLink($value) }}" @class(['status-chip', 'is-active' => $filters['status'] === $value]) data-status-chip="{{ $value }}"
                   @if ($filters['status'] === $value) aria-current="true" @endif>{{ $label }} <span class="chip-count">{{ $chips[$value] }}</span></a>
            @endforeach
        </nav>

        {{-- Cara baca singkat (pengganti catatan panjang di bawah tabel). --}}
        <ul class="stock-legend" aria-label="Arti label">
            <li><span class="pill no-dot is-danger">Habis</span> pernah ada stok, sekarang 0</li>
            <li><span class="pill no-dot is-warning">Menipis</span> stok sudah di batas minimum</li>
            <li><span class="pill no-dot is-gold">Segera habis</span> diperkirakan habis ≤ {{ OwnerStock::SOON_DAYS }} hari</li>
            <li><b>saran beli N pcs</b> jumlah yang sebaiknya dibeli</li>
            <li><b>±N hari lagi</b> perkiraan stok cukup sampai</li>
            <li><b class="muted">0 abu-abu</b> belum pernah distok di toko itu</li>
        </ul>

        <form method="GET" action="{{ route('owner.stok') }}#stok-tabel" class="owner-filters stock-filters">
            <input type="hidden" name="status" value="{{ $filters['status'] }}">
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
                        <th scope="col" class="num" title="Batas stok minimum, diatur Admin di menu Sparepart">Stok min</th>
                        @foreach ($branches as $branch)
                            <th scope="col" class="stock-branch-col">
                                <span class="branch-code">{{ $branch->code }}</span>
                                <span class="stock-branch-name">Toko {{ $shortName($branch) }}</span>
                            </th>
                        @endforeach
                        @if ($branches->count() > 1)
                            <th scope="col" class="num">Total</th>
                        @endif
                    </tr>
                </thead>
                <tbody>
                    @forelse ($rows as $row)
                        <tr data-stock-row="{{ $row['part']->id }}">
                            <th scope="row">
                                <a href="{{ route('owner.stok.part', $row['part']) }}">{{ $row['part']->name }}</a>
                                <span class="cell-sub">{{ $row['category'] }}@if ($row['part']->sku) · {{ $row['part']->sku }}@endif</span>
                            </th>
                            <td class="num">{{ $row['min_stock'] }}</td>
                            @foreach ($branches as $branch)
                                @php($cell = $row['cells'][$branch->id])
                                <td data-cell="{{ $branch->code }}" data-status="{{ $cell['status'] }}">
                                    <div class="stock-cell is-{{ $cell['status'] }}">
                                        <strong>{{ $cell['available'] }}</strong>
                                        @if (! in_array($cell['status'], ['aman', 'kosong'], true))
                                            <span class="pill no-dot {{ $pill[$cell['status']][0] }}">{{ $pill[$cell['status']][1] }}</span>
                                        @endif
                                        @if ($cell['available'] > 0)
                                            <small>{{ $cell['days_left'] !== null ? '±'.$cell['days_left'].' hari lagi' : 'belum terpakai 30 hari' }}</small>
                                        @elseif ($cell['suggest'] > 0)
                                            <small>saran beli {{ $cell['suggest'] }} pcs</small>
                                        @endif
                                    </div>
                                </td>
                            @endforeach
                            @if ($branches->count() > 1)
                                <td class="num"><strong>{{ $row['total'] }}</strong></td>
                            @endif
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

        @if ($rows->hasPages())
            <div class="customers-footer">
                <span>Menampilkan {{ $rows->firstItem() }}–{{ $rows->lastItem() }} dari {{ $rows->total() }}</span>
                <nav class="customer-pagination" aria-label="Halaman stok">
                    @if ($rows->onFirstPage())
                        <span class="customer-btn small disabled" aria-disabled="true">Sebelumnya</span>
                    @else
                        <a href="{{ $rows->previousPageUrl() }}" class="customer-btn small" rel="prev">Sebelumnya</a>
                    @endif
                    <span class="page-info">Halaman {{ $rows->currentPage() }} dari {{ $rows->lastPage() }}</span>
                    @if ($rows->hasMorePages())
                        <a href="{{ $rows->nextPageUrl() }}" class="customer-btn small" rel="next">Berikutnya</a>
                    @else
                        <span class="customer-btn small disabled" aria-disabled="true">Berikutnya</span>
                    @endif
                </nav>
            </div>
        @endif
    </section>

@endsection
