@extends('admin.pesanan.layout')

@section('title', 'Retur Supplier')
@section('heading', 'Sparepart')

@section('content')

    <section class="customers-heading">
        <a href="{{ route('admin.sparepart') }}" class="customer-back">← Katalog Sparepart</a>
        <p class="eyebrow">CABANG INI</p>
        <h2>Retur ke Supplier</h2>
        <p class="customers-description">Barang retur keluar dari stok saat dikirim. Jawaban supplier bisa dipecah: tukar barang (masuk stok tersedia), potong nota / uang kembali, atau ditolak (kembali ke stok asal). Tidak bisa diubah/dihapus.</p>
    </section>

    <section class="customers-card customer-form-card">
        <p class="field-label">KIRIM RETUR</p>
        @if ($errors->any())
            <div class="customer-alert" role="alert">{{ $errors->first() }}</div>
        @endif
        @if ($suppliers->isEmpty())
            <p class="customers-description">Belum ada supplier aktif. <a href="{{ route('admin.supplier') }}">Tambah supplier</a> dulu.</p>
        @else
            <form method="POST" action="{{ route('admin.retur-supplier.store') }}" class="lookup-form" style="flex-wrap:wrap" data-return-form>
                @csrf
                <input type="hidden" name="submission_token" value="{{ $token }}">
                <div class="form-field">
                    <label for="supplier_id">Supplier</label>
                    <select id="supplier_id" name="supplier_id" required>
                        @foreach ($suppliers as $supplier)
                            <option value="{{ $supplier->id }}" @selected((int) old('supplier_id') === $supplier->id)>{{ $supplier->name }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="form-field" style="min-width:240px">
                    <label for="spare_part_id">Sparepart</label>
                    <select id="spare_part_id" name="spare_part_id" required>
                        @foreach ($parts as $part)
                            <option value="{{ $part->id }}" @selected((int) old('spare_part_id', request('sparepart')) === $part->id)>
                                {{ $part->name }}{{ $part->sku ? ' · '.$part->sku : '' }} — tersedia {{ $part->branchBalance?->available ?? 0 }}, rusak {{ $part->branchBalance?->damaged ?? 0 }}
                            </option>
                        @endforeach
                    </select>
                </div>
                <div class="form-field">
                    <label for="source">Dari</label>
                    <select id="source" name="source" required>
                        @foreach ($sources as $source)
                            <option value="{{ $source->value }}" @selected(old('source', 'rusak') === $source->value)>{{ $source->label() }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="form-field">
                    <label for="quantity">Jumlah (pcs)</label>
                    <input type="number" id="quantity" name="quantity" min="1" required value="{{ old('quantity', 1) }}" style="width:90px">
                </div>
                <div class="form-field">
                    <label for="sent_on">Tanggal kirim</label>
                    <input type="date" id="sent_on" name="sent_on" required max="{{ $today }}" value="{{ old('sent_on', $today) }}">
                </div>
                <div class="form-field" style="flex:1;min-width:220px">
                    <label for="reason">Alasan</label>
                    <input type="text" id="reason" name="reason" maxlength="500" required value="{{ old('reason') }}" placeholder="Contoh: LCD bergaris dari awal / salah tipe">
                </div>
                <button type="submit" class="customer-btn primary">Kirim Retur</button>
            </form>
        @endif
    </section>

    <section class="customers-card">
        <div style="padding:16px 16px 0;display:flex;gap:8px">
            <a href="{{ route('admin.retur-supplier') }}" class="customer-btn small {{ $open ? 'primary' : 'ghost' }}">Menunggu jawaban</a>
            <a href="{{ route('admin.retur-supplier', ['status' => 'semua']) }}" class="customer-btn small {{ $open ? 'ghost' : 'primary' }}">Semua</a>
        </div>
        @if ($returns->isEmpty())
            <p class="customers-description" style="padding:16px">{{ $open ? 'Tidak ada retur yang menunggu jawaban supplier.' : 'Belum ada retur.' }}</p>
        @else
            <table class="history-table" style="margin-top:12px">
                <thead><tr><th>Tanggal</th><th>Supplier</th><th>Sparepart</th><th>Dari</th><th>Jumlah</th><th>Menunggu</th><th></th></tr></thead>
                <tbody>
                    @foreach ($returns as $return)
                        <tr>
                            <td>{{ $return->sent_on->locale('id')->translatedFormat('j M Y') }}</td>
                            <td>{{ $return->supplier->name }}</td>
                            <td>{{ $return->sparePart->name }}</td>
                            <td>{{ $return->source->label() }}</td>
                            <td>{{ $return->quantity }} pcs</td>
                            <td data-pending>{{ $return->pendingQuantity() }} pcs</td>
                            <td><a href="{{ route('admin.retur-supplier.show', $return) }}" class="customer-btn ghost small">Detail</a></td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
            @if ($returns->hasPages())
                <nav class="customer-pagination" aria-label="Navigasi retur" style="margin:12px 16px">
                    @unless ($returns->onFirstPage())<a href="{{ $returns->previousPageUrl() }}" class="customer-btn small" rel="prev">Sebelumnya</a>@endunless
                    <span class="page-info">Halaman {{ $returns->currentPage() }} dari {{ $returns->lastPage() }}</span>
                    @if ($returns->hasMorePages())<a href="{{ $returns->nextPageUrl() }}" class="customer-btn small" rel="next">Berikutnya</a>@endif
                </nav>
            @endif
        @endif
    </section>

@endsection
