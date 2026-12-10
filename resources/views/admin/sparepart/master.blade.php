@extends($ws->layout())

@section('title', 'Kategori & Model HP')
@section('heading', 'Sparepart')

@section('content')

    @include('admin.sparepart._tabs')

    <section class="page-head">
        <p>Dipakai bersama semua toko. Tidak bisa dihapus; nonaktifkan bila tidak dipakai lagi.</p>
    </section>

    @if ($errors->any())
        <div class="customer-alert" role="alert">{{ $errors->first() }}</div>
    @endif

    <section class="customers-card customer-form-card">
        <p class="field-label">KATEGORI SPAREPART ({{ $categories->count() }})</p>
        <form method="POST" action="{{ $ws->route('master-sparepart.kategori.store') }}" class="lookup-form">
            @csrf
            <div class="form-field">
                <label for="category_name">Kategori baru</label>
                <input type="text" id="category_name" name="name" maxlength="100" required placeholder="Contoh: Flexible">
            </div>
            <button type="submit" class="customer-btn">Tambah</button>
        </form>
        <table class="history-table model-table">
            <thead><tr><th>Nama</th><th>Status</th><th>Garansi default</th><th class="cell-action">Aksi</th></tr></thead>
            <tbody>
                @foreach ($categories as $category)
                    <tr>
                        <td>{{ $category->name }}</td>
                        <td>@if ($category->is_active)<span class="pill pill-success">Aktif</span>@else<span class="pill pill-neutral">Nonaktif</span>@endif</td>
                        <td>
                            <form method="POST" action="{{ $ws->route('master-sparepart.kategori.garansi', $category) }}" class="inline-form">
                                @csrf @method('PATCH')
                                <select name="warranty_days" class="toolbar-select" aria-label="Garansi default {{ $category->name }}">
                                    @foreach (config('warranties.day_options') as $days)
                                        <option value="{{ $days }}" @selected($category->warranty_days === $days)>{{ $days ? $days.' hari' : 'Tanpa garansi' }}</option>
                                    @endforeach
                                </select>
                                <button type="submit" class="customer-btn ghost small">Simpan</button>
                            </form>
                        </td>
                        <td class="cell-action">
                            <form method="POST" action="{{ $ws->route('master-sparepart.kategori.toggle', $category) }}">
                                @csrf @method('PATCH')
                                <button type="submit" class="customer-btn ghost small">{{ $category->is_active ? 'Nonaktifkan' : 'Aktifkan' }}</button>
                            </form>
                        </td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    </section>

    <section class="customers-card customer-form-card" id="model-hp">
        <p class="field-label">MODEL HP ({{ $modelTotal }})</p>
        <form method="POST" action="{{ $ws->route('master-sparepart.model.store') }}" class="lookup-form">
            @csrf
            <div class="form-field">
                <label for="brand">Merek</label>
                <input type="text" id="brand" name="brand" maxlength="50" required value="{{ $brand }}" placeholder="Contoh: Samsung" list="brand-options">
                <datalist id="brand-options">
                    @foreach ($brands->keys() as $option)<option value="{{ $option }}"></option>@endforeach
                </datalist>
            </div>
            <div class="form-field">
                <label for="model_name">Model</label>
                <input type="text" id="model_name" name="name" maxlength="100" required placeholder="Contoh: Galaxy A15">
            </div>
            <button type="submit" class="customer-btn">Tambah</button>
        </form>
        @if ($brands->isNotEmpty())
            <nav class="status-chips brand-chips" aria-label="Filter merek">
                <a href="{{ $ws->route('master-sparepart') }}#model-hp" @class(['status-chip', 'is-active' => ! $brand]) @if (! $brand) aria-current="true" @endif>
                    Semua <span class="chip-count">{{ $modelTotal }}</span>
                </a>
                @foreach ($brands as $option => $count)
                    <a href="{{ $ws->route('master-sparepart', ['merek' => $option]) }}#model-hp"
                       @class(['status-chip', 'is-active' => $brand === $option]) @if ($brand === $option) aria-current="true" @endif
                       data-brand-chip="{{ $option }}">
                        {{ $option }} <span class="chip-count">{{ $count }}</span>
                    </a>
                @endforeach
            </nav>
        @endif
        @if ($deviceModels->isEmpty())
            <p class="customers-description" style="margin-top:12px">Belum ada model HP.</p>
        @else
            <table class="history-table model-table">
                <thead><tr><th>Model</th><th>Status</th><th class="cell-action">Aksi</th></tr></thead>
                <tbody>
                    @foreach ($deviceModels as $model)
                        <tr>
                            <td>@unless ($brand)<span class="muted">{{ $model->brand }}</span> @endunless{{ $model->name }}</td>
                            <td>@if ($model->is_active)<span class="pill pill-success">Aktif</span>@else<span class="pill pill-neutral">Nonaktif</span>@endif</td>
                            <td class="cell-action">
                                <form method="POST" action="{{ $ws->route('master-sparepart.model.toggle', $model) }}">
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
