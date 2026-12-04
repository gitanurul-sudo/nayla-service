{{-- Detail sparepart untuk Owner (Slice 12A, keputusan 5d 5e): stok per cabang + riwayat harga modal. --}}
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
    $change = $history['last'] !== null && $history['previous'] ? ($history['last'] - $history['previous']) / $history['previous'] * 100 : null;
@endphp

@section('title', $part->name)
@section('heading', 'Stok Sparepart')

@section('content')

    <header class="owner-head">
        <div>
            <a href="{{ route('owner.stok') }}" class="owner-back"><i data-lucide="arrow-left"></i> Stok Sparepart</a>
            <h2>{{ $part->name }}</h2>
            <p>{{ $part->category?->name ?? 'Tanpa kategori' }}@if ($part->sku) · SKU {{ $part->sku }}@endif · stok minimum {{ $part->min_stock }} (semua cabang)</p>
        </div>
    </header>

    @if ($row)
        <div class="branch-grid">
            @foreach ($branches as $branch)
                @php($cell = $row['cells'][$branch->id])
                <article class="branch-card" data-part-branch="{{ $branch->code }}">
                    <header class="bc-head">
                        <span class="branch-code">{{ $branch->code }}</span>
                        <div class="bc-title">
                            <strong>{{ preg_replace('/^Nayla Service\s*[–-]\s*/u', '', $branch->name) ?: $branch->name }}</strong>
                            <span class="pill {{ $pill[$cell['status']][0] }}">{{ $pill[$cell['status']][1] }}</span>
                        </div>
                    </header>
                    <a href="{{ route('owner.toko.sparepart.show', ['branch' => $branch->code, 'sparePart' => $part]) }}" class="shopping-manage" data-manage-part="{{ $branch->code }}">
                        <i data-lucide="sliders-horizontal"></i> Kelola stok di {{ $branch->code }}
                    </a>
                    <dl class="bc-stats">
                        <div><dt>Stok</dt><dd>{{ $cell['available'] }}</dd></div>
                        <div><dt>Pakai {{ OwnerStock::USAGE_DAYS }} hari</dt><dd>{{ $cell['usage'] }}</dd></div>
                        <div><dt>Perkiraan habis</dt><dd>{{ $cell['days_left'] !== null ? '±'.$cell['days_left'].' hari' : '—' }}</dd></div>
                        <div><dt>Saran beli</dt><dd>{{ $cell['suggest'] }}</dd></div>
                    </dl>
                </article>
            @endforeach
        </div>
    @endif

    <section class="owner-panel" aria-labelledby="cost-title">
        <div class="owner-panel-head">
            <h3 id="cost-title">Riwayat harga modal</h3>
            <span class="owner-meta">12 bulan terakhir · semua cabang</span>
        </div>

        <dl class="cost-summary">
            <div>
                <dt>Terakhir</dt>
                <dd data-cost="last">{{ $rp($history['last']) }}</dd>
                @if ($change !== null && abs($change) >= 0.5)
                    <small @class(['cost-up' => $change > 0, 'cost-down' => $change < 0])>
                        {{ $change > 0 ? 'Naik' : 'Turun' }} {{ number_format(abs($change), 1, ',', '.') }}% dari sebelumnya
                    </small>
                @elseif ($change !== null)
                    <small>Sama dengan sebelumnya</small>
                @endif
            </div>
            <div><dt>Termurah</dt><dd data-cost="min">{{ $rp($history['min']) }}</dd></div>
            <div><dt>Termahal</dt><dd data-cost="max">{{ $rp($history['max']) }}</dd></div>
            <div><dt>Rata-rata</dt><dd data-cost="average">{{ $rp($history['average']) }}</dd></div>
        </dl>

        <div class="owner-table-wrap">
            <table class="owner-table" data-cost-table>
                <thead>
                    <tr>
                        <th scope="col">Tanggal beli</th>
                        <th scope="col">Cabang</th>
                        <th scope="col">Supplier</th>
                        <th scope="col">Jumlah</th>
                        <th scope="col">Harga modal / pcs</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($history['lines'] as $line)
                        <tr data-cost-line>
                            <th scope="row">{{ $line['date']->format('d/m/Y') }}</th>
                            <td>{{ $line['branch']->code }}</td>
                            <td>{{ $line['supplier'] ?? '—' }}</td>
                            <td>{{ $line['quantity'] }}</td>
                            <td>{{ $rp($line['unit_cost']) }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="5" class="table-empty">Belum ada pembelian dalam 12 bulan terakhir.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </section>

@endsection
