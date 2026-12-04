{{-- Slice 13B: import stok dari file .xlsx/.csv (Admin = toko sendiri; Owner = toko yang dipilih). --}}
@extends($ws->layout())

@section('title', 'Import Sparepart')
@section('heading', 'Sparepart')

@section('content')

    <section class="customers-heading">
        <a href="{{ $ws->route('sparepart') }}" class="customer-back">← Katalog Sparepart</a>
        <p class="eyebrow">INVENTORI · IMPORT FILE</p>
        <h2>Import Sparepart &amp; Stok</h2>
        <p class="customers-description">Isi template di Excel, unggah, cek pratinjau, lalu simpan. Belum ada yang tersimpan sebelum kamu menekan Simpan di halaman pratinjau.</p>
    </section>

    @if ($errors->any())
        <div class="customer-alert" role="alert" data-import-error>{{ $errors->first() }}</div>
    @endif

    <div class="import-steps">
        <section class="customers-card import-card">
            <span class="import-step">1</span>
            <div>
                <h3>Unduh template</h3>
                <p>Kolom: Nama barang, Kategori, Merek/Kualitas, Tipe HP cocok, SKU, Stok min, Harga modal, Jumlah. Petunjuk &amp; daftar kategori ada di sheet kedua.</p>
                <a href="{{ $ws->route('sparepart.import.template') }}" class="customer-btn ghost" data-import-template><i data-lucide="download"></i><span>Unduh template .xlsx</span></a>
            </div>
        </section>

        <section class="customers-card import-card">
            <span class="import-step">2</span>
            <form method="POST" action="{{ $ws->route('sparepart.import.upload') }}" enctype="multipart/form-data" class="import-form">
                @csrf
                <h3>Unggah file</h3>

                <fieldset class="import-modes">
                    <legend>Jenis import</legend>
                    <label class="import-mode">
                        <input type="radio" name="mode" value="stok_awal" @checked(old('mode', 'stok_awal') === 'stok_awal')>
                        <span><strong>Stok awal</strong><small>Sekali saja saat mulai pakai aplikasi. Sparepart yang sudah punya stok di toko ini dilewati.</small></span>
                    </label>
                    <label class="import-mode">
                        <input type="radio" name="mode" value="barang_datang" @checked(old('mode') === 'barang_datang')>
                        <span><strong>Barang datang</strong><small>Dicatat sebagai satu pembelian bertanggal (riwayat harga modal tersimpan).</small></span>
                    </label>
                </fieldset>
                @error('mode') <p class="field-error">{{ $message }}</p> @enderror

                <div class="form-field">
                    <label for="file">File .xlsx atau .csv (maks 2 MB, 1.000 baris) <span aria-hidden="true">*</span></label>
                    <input type="file" id="file" name="file" accept=".xlsx,.csv" required>
                </div>

                <fieldset class="import-purchase">
                    <legend>Khusus barang datang</legend>
                    <div class="form-grid is-spaced">
                        <div class="form-field">
                            <label for="purchased_on">Tanggal datang</label>
                            <input type="date" id="purchased_on" name="purchased_on" max="{{ $today }}" value="{{ old('purchased_on', $today) }}">
                            @error('purchased_on') <p class="field-error">{{ $message }}</p> @enderror
                        </div>
                        <div class="form-field">
                            <label for="supplier_id">Supplier <span class="optional">(opsional)</span></label>
                            <select id="supplier_id" name="supplier_id">
                                <option value="">— Tanpa supplier —</option>
                                @foreach ($suppliers as $supplier)
                                    <option value="{{ $supplier->id }}" @selected((int) old('supplier_id') === $supplier->id)>{{ $supplier->name }}</option>
                                @endforeach
                            </select>
                            @error('supplier_id') <p class="field-error">{{ $message }}</p> @enderror
                        </div>
                        <div class="form-field">
                            <label for="supplier_invoice">No. nota supplier <span class="optional">(opsional)</span></label>
                            <input type="text" id="supplier_invoice" name="supplier_invoice" maxlength="100" value="{{ old('supplier_invoice') }}">
                        </div>
                        <div class="form-field">
                            <label for="note">Catatan <span class="optional">(opsional)</span></label>
                            <input type="text" id="note" name="note" maxlength="500" value="{{ old('note') }}">
                        </div>
                    </div>
                </fieldset>

                <button type="submit" class="customer-btn primary"><i data-lucide="upload"></i><span>Unggah &amp; cek</span></button>
            </form>
        </section>
    </div>

@endsection
