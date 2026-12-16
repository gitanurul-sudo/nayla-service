@extends($ws->layout())

@php($tz = config('orders.number_timezone'))
@php($mine = $part->branchBalance?->available ?? 0)
@php($damaged = $part->branchBalance?->damaged ?? 0)
@php($lastCost = $part->branchBalance?->last_cost)

@section('title', $part->name)
@section('heading', 'Sparepart')

@section('content')

    @include('admin.sparepart._tabs')

    <section class="detail-head">
        <div>
            <a href="{{ $ws->route('sparepart') }}" class="customer-back">← Katalog Sparepart</a>
            <div class="detail-title"><h2>{{ $part->name }}</h2></div>
            <p>{{ $part->sku ? 'Kode '.$part->sku.' · ' : '' }}Cocok: {{ $part->deviceModels->map->label()->join(', ') ?: '—' }}
                @unless ($part->is_active) · <strong>Nonaktif</strong> @endunless</p>
        </div>
        <div class="detail-actions"><a href="{{ $ws->route('sparepart.edit', $part) }}" class="customer-btn ghost"><i data-lucide="pencil-line"></i><span>Edit</span></a></div>
    </section>

    @if ($errors->any())
        <div class="customer-alert" role="alert">{{ $errors->first() }}</div>
    @endif

    {{-- Harga katalog (CR-UJI-9): sama untuk semua toko; ubah lewat Edit. --}}
    @php($rp = fn (?int $v) => $v === null ? '—' : 'Rp '.number_format($v, 0, ',', '.'))
    <section class="customers-card customer-form-card" id="harga">
        <p class="field-label">HARGA</p>
        <dl class="customer-detail price-detail">
            <div><dt>Harga pasang (normal)</dt><dd><strong data-detail-price="install">{{ $rp($part->install_price) }}</strong></dd></div>
            <div><dt>Harga pasang terendah (nego)</dt><dd data-detail-price="install_min">{{ $rp($part->install_price_min) }}</dd></div>
            <div><dt>Harga modal</dt><dd data-detail-price="cost">{{ $rp($part->cost_price) }}</dd></div>
            @if ($ws->showsShopPrice())
                <div><dt>Harga toko (ITC, jual lepas)</dt><dd data-detail-price="shop">{{ $rp($part->shop_price) }}</dd></div>
            @endif
        </dl>
        @if ($priceChanges->isNotEmpty())
            <details class="price-history">
                <summary>Riwayat perubahan harga ({{ $priceChanges->count() }} terakhir)</summary>
                <table class="history-table">
                    <thead><tr><th>Waktu</th><th>Oleh</th><th class="num">Pasang</th><th class="num">Terendah</th><th class="num">Modal</th>@if ($ws->showsShopPrice())<th class="num">Toko</th>@endif</tr></thead>
                    <tbody>
                        @foreach ($priceChanges as $change)
                            <tr>
                                <td class="nowrap">{{ $change->created_at->copy()->setTimezone($tz)->locale('id')->translatedFormat('j M Y, H:i') }}</td>
                                <td>{{ $change->changer?->name ?? '—' }}@if ($change->source === 'import') <small>(import)</small>@elseif ($change->source === 'purchase') <small>(stok masuk)</small>@endif</td>
                                <td class="num">{{ $rp($change->install_price) }}</td>
                                <td class="num">{{ $rp($change->install_price_min) }}</td>
                                <td class="num">{{ $rp($change->cost_price) }}</td>
                                @if ($ws->showsShopPrice())<td class="num">{{ $rp($change->shop_price) }}</td>@endif
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </details>
        @endif
        <p class="form-hint">Harga berlaku di semua toko. <a href="{{ $ws->route('sparepart.edit', $part) }}">Ubah harga</a>.</p>
    </section>

    {{-- Stok semua cabang aktif: baca saja (pengecualian isolasi disetujui pemilik). --}}
    <section class="customers-card customer-form-card">
        <p class="field-label">STOK PER CABANG</p>
        <table class="history-table">
            <thead><tr><th>Cabang</th><th>Stok tersedia</th></tr></thead>
            <tbody>
                @foreach ($branches as $row)
                    <tr>
                        <td>{{ $row['short'] }} @if ($row['branch_id'] === $branchId)<small>(cabang ini)</small>@endif</td>
                        <td><strong data-branch-stock="{{ $row['code'] }}">{{ $row['available'] }}</strong> pcs</td>
                    </tr>
                @endforeach
            </tbody>
        </table>
        <p class="form-hint">Stok cabang lain hanya bisa dilihat. Kirim stok ke cabang lain lewat <a href="{{ $ws->route('transfer-stok') }}">Transfer Stok</a>.</p>
        <form method="POST" action="{{ $ws->route('sparepart.stok-minimum', $part) }}" class="lookup-form" style="flex-wrap:wrap;align-items:flex-end;margin-top:12px" data-min-stock-form>
            @csrf
            @method('PATCH')
            <div class="form-field">
                <label for="min_stock">Stok minimum (semua cabang)</label>
                <input type="number" id="min_stock" name="min_stock" min="0" max="100000" required value="{{ old('min_stock', $part->min_stock) }}">
            </div>
            <button type="submit" class="customer-btn">Simpan</button>
        </form>
        @error('min_stock') <p class="field-error">{{ $message }}</p> @enderror
        <p class="form-hint">Stok di bawah atau sama dengan angka ini ditandai menipis dan masuk daftar belanja. 0 = tidak dipantau.</p>
        <p class="customers-description" style="margin-top:8px">
            Cabang ini: stok rusak <strong data-damaged>{{ $damaged }}</strong> pcs (tidak bisa dipakai) ·
            Modal pembelian terakhir <strong data-last-cost>{{ $lastCost === null ? '—' : 'Rp '.number_format($lastCost, 0, ',', '.') }}</strong>
            <small>(dari pembelian terakhir cabang ini)</small>
        </p>
    </section>

    <section class="customers-card customer-form-card">
        <p class="field-label">CATAT STOK CABANG INI (sekarang {{ $mine }} pcs)</p>
        <form method="POST" action="{{ $ws->route('sparepart.stok', $part) }}" class="lookup-form" style="flex-wrap:wrap">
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
        <p class="form-hint">Stok masuk dari supplier dicatat lewat <a href="{{ $ws->route('pembelian.create', ['sparepart' => $part->id]) }}" data-stockin-link>Stok Masuk</a>. "Tandai rusak" memindahkan stok tersedia ke stok rusak; "Buang barang rusak" mengurangi stok rusak.</p>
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
