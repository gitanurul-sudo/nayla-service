@extends('admin.pesanan.layout')

@php($tz = config('orders.number_timezone'))
@php($mine = $part->branchBalance?->available ?? 0)
@php($damaged = $part->branchBalance?->damaged ?? 0)
@php($lastCost = $part->branchBalance?->last_cost)

@section('title', $part->name)
@section('heading', 'Sparepart')

@section('content')

    <section class="customers-heading customers-heading-row">
        <div>
            <a href="{{ route('admin.sparepart') }}" class="customer-back">← Katalog Sparepart</a>
            <p class="eyebrow">{{ mb_strtoupper($part->category->name) }}</p>
            <h2>{{ $part->name }}</h2>
            <p class="customers-description">
                {{ $part->sku ? 'Kode '.$part->sku.' · ' : '' }}Cocok: {{ $part->deviceModels->map->label()->join(', ') ?: '—' }}
                @unless ($part->is_active) · <strong>Nonaktif</strong> @endunless
            </p>
        </div>
        <a href="{{ route('admin.sparepart.edit', $part) }}" class="customer-btn ghost"><i data-lucide="pencil-line"></i><span>Edit</span></a>
    </section>

    @if ($errors->any())
        <div class="customer-alert" role="alert">{{ $errors->first() }}</div>
    @endif

    {{-- Stok semua cabang aktif: baca saja (pengecualian isolasi disetujui pemilik). --}}
    <section class="customers-card customer-form-card">
        <p class="field-label">STOK PER CABANG</p>
        <table class="history-table">
            <thead><tr><th>Cabang</th><th>Stok tersedia</th></tr></thead>
            <tbody>
                @foreach ($branches as $row)
                    <tr>
                        <td>{{ $row['code'] }} · {{ $row['name'] }} @if ($row['branch_id'] === $branchId)<small>(cabang ini)</small>@endif</td>
                        <td><strong data-branch-stock="{{ $row['code'] }}">{{ $row['available'] }}</strong> pcs</td>
                    </tr>
                @endforeach
            </tbody>
        </table>
        <p class="form-hint">Stok cabang lain hanya bisa dilihat. Pindah stok antar cabang belum tersedia.</p>
        <p class="customers-description" style="margin-top:8px">
            Cabang ini: stok rusak <strong data-damaged>{{ $damaged }}</strong> pcs (tidak bisa dipakai) ·
            Harga modal terakhir <strong data-last-cost>{{ $lastCost === null ? '—' : 'Rp '.number_format($lastCost, 0, ',', '.') }}</strong>
            <small>(dari pembelian terakhir cabang ini)</small>
        </p>
    </section>

    <section class="customers-card customer-form-card">
        <p class="field-label">CATAT STOK CABANG INI (sekarang {{ $mine }} pcs)</p>
        <form method="POST" action="{{ route('admin.sparepart.stok', $part) }}" class="lookup-form" style="flex-wrap:wrap">
            @csrf
            <input type="hidden" name="submission_token" value="{{ $token }}">
            <div class="form-field">
                <label for="type">Jenis</label>
                <select id="type" name="type" required>
                    @foreach ($types as $type)
                        @if ($type !== \App\Modules\Inventory\Enums\StockMovementType::StokAwal || $canInitialize)
                            <option value="{{ $type->value }}" @selected(old('type') === $type->value)>{{ $type->label() }}</option>
                        @endif
                    @endforeach
                </select>
            </div>
            <div class="form-field">
                <label for="quantity">Jumlah (pcs)</label>
                <input type="number" id="quantity" name="quantity" min="1" max="100000" required value="{{ old('quantity') }}">
            </div>
            <div class="form-field" style="flex:1;min-width:220px">
                <label for="reason">Alasan (wajib selain stok awal)</label>
                <input type="text" id="reason" name="reason" maxlength="500" value="{{ old('reason') }}" placeholder="Contoh: hasil hitung ulang rak">
            </div>
            <button type="submit" class="customer-btn primary">Simpan</button>
        </form>
        <p class="form-hint">Stok masuk dari supplier dicatat lewat <a href="{{ route('admin.pembelian.create') }}">Pembelian</a>. "Tandai rusak" memindahkan stok tersedia ke stok rusak; "Buang barang rusak" mengurangi stok rusak.</p>
    </section>

    <section class="customers-card customer-form-card">
        <p class="field-label">RIWAYAT MUTASI CABANG INI</p>
        @if ($movements->isEmpty())
            <p class="customers-description">Belum ada mutasi.</p>
        @else
            <table class="history-table">
                <thead><tr><th>Waktu</th><th>Jenis</th><th>Tersedia</th><th>Saldo</th><th>Rusak</th><th>Harga modal</th><th>Alasan</th><th>Oleh</th></tr></thead>
                <tbody>
                    @foreach ($movements as $movement)
                        <tr>
                            <td>{{ $movement->created_at->copy()->setTimezone($tz)->locale('id')->translatedFormat('j M Y, H:i') }}</td>
                            <td>{{ $movement->type->label() }}</td>
                            <td>{{ $movement->quantity > 0 ? '+' : '' }}{{ $movement->quantity }}</td>
                            <td>{{ $movement->balance_after }}</td>
                            <td>{{ $movement->damaged_quantity === 0 ? '—' : ($movement->damaged_quantity > 0 ? '+' : '').$movement->damaged_quantity.' → '.$movement->damaged_after }}</td>
                            <td>{{ $movement->unit_cost === null ? '—' : 'Rp '.number_format($movement->unit_cost, 0, ',', '.') }}</td>
                            <td>{{ $movement->reason ?? '—' }}</td>
                            <td>{{ $movement->creator->name }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
            @if ($movements->hasPages())
                <nav class="customer-pagination" aria-label="Navigasi riwayat mutasi" style="margin-top:12px">
                    @unless ($movements->onFirstPage())<a href="{{ $movements->previousPageUrl() }}" class="customer-btn small" rel="prev">Sebelumnya</a>@endunless
                    <span class="page-info">Halaman {{ $movements->currentPage() }} dari {{ $movements->lastPage() }}</span>
                    @if ($movements->hasMorePages())<a href="{{ $movements->nextPageUrl() }}" class="customer-btn small" rel="next">Berikutnya</a>@endif
                </nav>
            @endif
        @endif
    </section>

@endsection
