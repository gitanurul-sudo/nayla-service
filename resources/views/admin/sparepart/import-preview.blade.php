{{-- Slice 13B: pratinjau import. Ada error → tidak bisa simpan (keputusan 3a). --}}
@extends($ws->layout())

@php
    use App\Modules\Payments\Models\Payment;
    use App\Modules\Purchases\Imports\StockImportPlan;

    $purchase = $data['mode'] === StockImportPlan::MODE_PURCHASE;
    $s = $plan['summary'];
    $stockLabel = [
        'initial' => ['is-success', 'Stok awal'],
        'purchase' => ['is-success', 'Barang datang'],
        'skip' => ['is-muted', 'Dilewati (sudah ada stok)'],
        'none' => ['is-muted', 'Katalog saja'],
    ];
@endphp

@section('title', 'Pratinjau Import')
@section('heading', 'Sparepart')

@section('content')

    @include('admin.sparepart._tabs')

    <section class="detail-head">
        <div>
            <a href="{{ $ws->route('sparepart.import') }}" class="customer-back">← Unggah file lain</a>
            <div class="detail-title"><h2>{{ $data['file'] }}</h2></div>
            <p>@if ($purchase)
                Tanggal {{ \Carbon\CarbonImmutable::parse($data['meta']['purchased_on'])->format('d/m/Y') }} · {{ $supplier?->name ?? 'Tanpa supplier' }}@if ($data['meta']['supplier_invoice']) · nota {{ $data['meta']['supplier_invoice'] }}@endif
            @else
                Stok awal toko ini. Sparepart yang sudah punya stok dilewati.
            @endif</p>
        </div>
    </section>

    <dl class="import-summary">
        <div><dt>Baris</dt><dd>{{ $s['rows'] }}</dd></div>
        <div><dt>Sparepart baru</dt><dd>{{ $s['new_parts'] }}</dd></div>
        <div><dt>Tipe HP baru</dt><dd>{{ $s['new_models'] }}</dd></div>
        <div><dt>Tambah stok</dt><dd>{{ $s['stocked'] }} <small>({{ $s['quantity'] }} pcs)</small></dd></div>
        <div><dt>Harga diperbarui</dt><dd data-import-priced>{{ $s['priced'] ?? 0 }}</dd></div>
        <div><dt>Nilai modal</dt><dd>{{ Payment::rupiah($s['cost']) }}</dd></div>
        <div @class(['is-danger' => $plan['error_count'] > 0])><dt>Baris error</dt><dd data-import-errors="{{ $plan['error_count'] }}">{{ $plan['error_count'] }}</dd></div>
    </dl>

    @if ($plan['error_count'] > 0)
        <div class="customer-alert" role="alert">Ada {{ $plan['error_count'] }} baris error. Perbaiki di file lalu unggah ulang — belum ada yang disimpan.</div>
    @else
        <form method="POST" action="{{ $ws->route('sparepart.import.store', ['token' => $token]) }}" class="import-confirm" data-import-confirm>
            @csrf
            <p>Semua baris valid. Simpan sekarang ke toko ini?</p>
            <button type="submit" class="customer-btn primary"><i data-lucide="check"></i><span>Simpan import</span></button>
        </form>
    @endif

    <section class="customers-card">
        <div class="history-table-wrap import-table-wrap">
            <table class="history-table import-table">
                <thead>
                    <tr>
                        <th scope="col">Baris</th>
                        <th scope="col">Sparepart</th>
                        <th scope="col">Kategori</th>
                        <th scope="col">Tipe HP</th>
                        <th scope="col">Jumlah</th>
                        <th scope="col">Harga modal</th>
                        <th scope="col">Harga pasang</th>
                        <th scope="col">Hasil</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($plan['rows'] as $row)
                        <tr @class(['has-error' => $row['errors'] !== []]) data-import-row="{{ $row['line'] }}">
                            <td>{{ $row['line'] }}</td>
                            <td>
                                <strong>{{ $row['full_name'] ?? '—' }}</strong>
                                <span class="cell-sub">{{ $row['part_id'] ? 'Sudah ada di katalog' : 'Sparepart baru' }}@if ($row['sku']) · SKU {{ $row['sku'] }}@endif @if (! $row['part_id']) · min {{ $row['min_stock'] }}@endif</span>
                            </td>
                            <td>{{ $row['category'] ?? '—' }}</td>
                            <td>
                                {{ $row['models'] === [] ? '—' : implode(', ', $row['models']) }}
                                @if ($row['new_models'] !== [])
                                    <span class="cell-sub">baru: {{ implode(', ', $row['new_models']) }}</span>
                                @endif
                            </td>
                            <td>{{ $row['quantity'] ?: '—' }}</td>
                            <td>{{ $row['unit_cost'] !== null ? Payment::rupiah($row['unit_cost']) : '—' }}</td>
                            <td>
                                {{ isset($row['prices']['install_price']) ? Payment::rupiah($row['prices']['install_price']) : '—' }}
                                @isset($row['prices']['install_price_min'])<span class="cell-sub">min {{ Payment::rupiah($row['prices']['install_price_min']) }}</span>@endisset
                            </td>
                            <td>
                                @if ($row['errors'] !== [])
                                    <ul class="import-errors">
                                        @foreach ($row['errors'] as $error)
                                            <li>{{ $error }}</li>
                                        @endforeach
                                    </ul>
                                @else
                                    <span class="import-pill {{ $stockLabel[$row['stock']][0] }}">{{ $stockLabel[$row['stock']][1] }}</span>
                                @endif
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    </section>

@endsection
