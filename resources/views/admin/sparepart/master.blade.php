@extends('admin.pesanan.layout')

@section('title', 'Kategori & Model HP')
@section('heading', 'Sparepart')

@section('content')

    <section class="customers-heading">
        <a href="{{ route('admin.sparepart') }}" class="customer-back">← Katalog Sparepart</a>
        <p class="eyebrow">DATA MASTER GLOBAL</p>
        <h2>Kategori Sparepart & Model HP</h2>
        <p class="customers-description">Dipakai bersama semua toko. Tidak bisa dihapus; nonaktifkan bila tidak dipakai lagi.</p>
    </section>

    @if ($errors->any())
        <div class="customer-alert" role="alert">{{ $errors->first() }}</div>
    @endif

    <section class="customers-card customer-form-card">
        <p class="field-label">KATEGORI SPAREPART ({{ $categories->count() }})</p>
        <form method="POST" action="{{ route('admin.master-sparepart.kategori.store') }}" class="lookup-form">
            @csrf
            <div class="form-field">
                <label for="category_name">Kategori baru</label>
                <input type="text" id="category_name" name="name" maxlength="100" required placeholder="Contoh: Flexible">
            </div>
            <button type="submit" class="customer-btn">Tambah</button>
        </form>
        <table class="history-table" style="margin-top:12px">
            <thead><tr><th>Nama</th><th>Status</th><th>Garansi default</th><th>Aksi</th></tr></thead>
            <tbody>
                @foreach ($categories as $category)
                    <tr>
                        <td>{{ $category->name }}</td>
                        <td>{{ $category->is_active ? 'Aktif' : 'Nonaktif' }}</td>
                        <td>
                            <form method="POST" action="{{ route('admin.master-sparepart.kategori.garansi', $category) }}" style="display:flex;gap:6px">
                                @csrf @method('PATCH')
                                <select name="warranty_days" aria-label="Garansi default {{ $category->name }}">
                                    @foreach (config('warranties.day_options') as $days)
                                        <option value="{{ $days }}" @selected($category->warranty_days === $days)>{{ $days ? $days.' hari' : 'Tanpa garansi' }}</option>
                                    @endforeach
                                </select>
                                <button type="submit" class="customer-btn ghost small">Simpan</button>
                            </form>
                        </td>
                        <td>
                            <form method="POST" action="{{ route('admin.master-sparepart.kategori.toggle', $category) }}">
                                @csrf @method('PATCH')
                                <button type="submit" class="customer-btn ghost small">{{ $category->is_active ? 'Nonaktifkan' : 'Aktifkan' }}</button>
                            </form>
                        </td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    </section>

    <section class="customers-card customer-form-card">
        <p class="field-label">MODEL HP ({{ $deviceModels->count() }})</p>
        <form method="POST" action="{{ route('admin.master-sparepart.model.store') }}" class="lookup-form">
            @csrf
            <div class="form-field">
                <label for="brand">Merek</label>
                <input type="text" id="brand" name="brand" maxlength="50" required placeholder="Contoh: iPhone">
            </div>
            <div class="form-field">
                <label for="model_name">Model</label>
                <input type="text" id="model_name" name="name" maxlength="100" required placeholder="Contoh: 11">
            </div>
            <button type="submit" class="customer-btn">Tambah</button>
        </form>
        @if ($deviceModels->isEmpty())
            <p class="customers-description" style="margin-top:12px">Belum ada model HP.</p>
        @else
            <table class="history-table" style="margin-top:12px">
                <thead><tr><th>Model</th><th>Status</th><th>Aksi</th></tr></thead>
                <tbody>
                    @foreach ($deviceModels as $model)
                        <tr>
                            <td>{{ $model->label() }}</td>
                            <td>{{ $model->is_active ? 'Aktif' : 'Nonaktif' }}</td>
                            <td>
                                <form method="POST" action="{{ route('admin.master-sparepart.model.toggle', $model) }}">
                                    @csrf @method('PATCH')
                                    <button type="submit" class="customer-btn ghost small">{{ $model->is_active ? 'Nonaktifkan' : 'Aktifkan' }}</button>
                                </form>
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        @endif
    </section>

@endsection
