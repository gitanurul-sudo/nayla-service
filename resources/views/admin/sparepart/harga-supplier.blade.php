{{-- CR-UJI-31: update harga katalog dari Excel daftar harga supplier (format asli dari supplier). --}}
@extends($ws->layout())

@section('title', 'Harga Supplier')
@section('heading', 'Sparepart')

@section('content')

    @include('admin.sparepart._tabs')

    <section class="page-head">
        <p>Perbarui harga katalog dari Excel daftar harga supplier (contoh: "NAYLA SPAREPART 12 DESEMBER 2026.xlsx"). Excel diunggah apa adanya, tidak perlu diubah.</p>
    </section>

    @if ($errors->any())
        <div class="customer-alert" role="alert" data-price-list-error>{{ $errors->first() }}</div>
    @endif

    <ol class="price-steps" aria-label="Langkah">
        <li><span>1</span><div><strong>Unggah Excel</strong><small>Pilih file dari supplier, klik <em>Unggah &amp; bandingkan</em>.</small></div></li>
        <li><span>2</span><div><strong>Pilih arti angka</strong><small>Kalau ada kolom tanpa keterangan (kotak kuning).</small></div></li>
        <li><span>3</span><div><strong>Cek barang baru</strong><small>Tambah, sama dengan barang lama, atau lewati.</small></div></li>
        <li><span>4</span><div><strong>Cek perubahan harga</strong><small>Salah? Klik <em>Ubah harga</em> di barisnya.</small></div></li>
        <li><span>5</span><div><strong>Klik Simpan harga</strong><small>Sebelum itu belum ada yang berubah.</small></div></li>
    </ol>

    <div class="import-steps">
        <section class="customers-card import-card">
            <span class="import-step">1</span>
            <form method="POST" action="{{ $ws->route('sparepart.harga-supplier.upload') }}" enctype="multipart/form-data" class="import-form">
                @csrf
                <h3>Unggah Excel supplier</h3>
                <div class="form-field">
                    <label for="file">File .xlsx (maks 5 MB) <span aria-hidden="true">*</span></label>
                    <input type="file" id="file" name="file" accept=".xlsx" required>
                </div>
                <button type="submit" class="customer-btn primary"><i data-lucide="upload"></i><span>Unggah &amp; bandingkan</span></button>
            </form>
        </section>

        <section class="customers-card import-card">
            <span class="import-step">?</span>
            <div>
                <h3>Cara aplikasi membaca Excel</h3>
                <ul class="price-list-rules">
                    <li><strong>GROSIR</strong> → harga modal · <strong>TOKO ITC / NITC</strong> → harga toko · <strong>USER / PASANG</strong> → harga pasang</li>
                    <li>"280/250" = harga pasang 280.000, terendah saat nego 250.000. Angka kecil dibaca ribuan (110 = Rp110.000).</li>
                    <li>Kolom tanpa keterangan tidak langsung dipakai: kamu pilih artinya di halaman berikutnya.</li>
                    <li>Kolom kosong = harga lama tidak diubah. Stok tidak pernah berubah dari sini.</li>
                </ul>
            </div>
        </section>
    </div>

@endsection
