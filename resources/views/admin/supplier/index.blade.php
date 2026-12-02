@extends('admin.pesanan.layout')

@section('title', 'Supplier')
@section('heading', 'Sparepart')

@section('content')

    <section class="customers-heading">
        <a href="{{ route('admin.sparepart') }}" class="customer-back">← Katalog Sparepart</a>
        <p class="eyebrow">DATA MASTER GLOBAL</p>
        <h2>Supplier</h2>
        <p class="customers-description">Dipakai bersama semua toko untuk pembelian dan retur. Tidak bisa dihapus; nonaktifkan bila tidak dipakai lagi.</p>
    </section>

    @if ($errors->any())
        <div class="customer-alert" role="alert">{{ $errors->first() }}</div>
    @endif

    <section class="customers-card customer-form-card">
        <p class="field-label">TAMBAH SUPPLIER</p>
        <form method="POST" action="{{ route('admin.supplier.store') }}" class="lookup-form" style="flex-wrap:wrap">
            @csrf
            <div class="form-field">
                <label for="name">Nama <span aria-hidden="true">*</span></label>
                <input type="text" id="name" name="name" maxlength="100" required value="{{ old('name') }}" placeholder="Contoh: Toko Part Jaya">
            </div>
            <div class="form-field">
                <label for="phone">No. telepon / WA</label>
                <input type="text" id="phone" name="phone" maxlength="20" value="{{ old('phone') }}">
            </div>
            <div class="form-field" style="flex:1;min-width:220px">
                <label for="address">Alamat</label>
                <input type="text" id="address" name="address" maxlength="255" value="{{ old('address') }}">
            </div>
            <button type="submit" class="customer-btn primary">Tambah</button>
        </form>
    </section>

    <section class="customers-card customer-form-card">
        <p class="field-label">DAFTAR SUPPLIER ({{ $suppliers->count() }})</p>
        @if ($suppliers->isEmpty())
            <p class="customers-description">Belum ada supplier.</p>
        @else
            <table class="history-table">
                <thead><tr><th>Nama</th><th>Telepon</th><th>Alamat</th><th>Status</th><th>Aksi</th></tr></thead>
                <tbody>
                    @foreach ($suppliers as $supplier)
                        <tr>
                            <td>{{ $supplier->name }}</td>
                            <td>{{ $supplier->phone ?? '—' }}</td>
                            <td>{{ $supplier->address ?? '—' }}</td>
                            <td>{{ $supplier->is_active ? 'Aktif' : 'Nonaktif' }}</td>
                            <td style="display:flex;gap:6px">
                                <a href="{{ route('admin.supplier.edit', $supplier) }}" class="customer-btn ghost small">Edit</a>
                                <form method="POST" action="{{ route('admin.supplier.toggle', $supplier) }}">
                                    @csrf @method('PATCH')
                                    <button type="submit" class="customer-btn ghost small">{{ $supplier->is_active ? 'Nonaktifkan' : 'Aktifkan' }}</button>
                                </form>
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        @endif
    </section>

@endsection
