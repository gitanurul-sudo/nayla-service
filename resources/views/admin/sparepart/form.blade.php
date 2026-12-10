@extends($ws->layout())

@php($editing = $part->exists)
@php($chosen = old('device_model_ids', $selectedModels))

@section('title', $editing ? 'Edit Sparepart' : 'Tambah Sparepart')
@section('heading', 'Sparepart')

@section('content')

    @include('admin.sparepart._tabs')

    <div class="page-narrow">

    <section class="detail-head">
        <div>
            <a href="{{ $editing ? $ws->route('sparepart.show', $part) : $ws->route('sparepart') }}" class="customer-back">← Kembali</a>
            <div class="detail-title"><h2>{{ $editing ? 'Edit '.$part->name : 'Tambah Sparepart' }}</h2></div>
            <p>Nama dipakai bersama semua toko. Stok diisi terpisah per cabang setelah disimpan.</p>
        </div>
    </section>

    <section class="customers-card customer-form-card">
        <form method="POST" action="{{ $editing ? $ws->route('sparepart.update', $part) : $ws->route('sparepart.store') }}">
            @csrf
            @if ($editing) @method('PUT') @endif

            <div class="form-grid is-spaced">
                <div class="form-field">
                    <label for="name">Nama barang <span aria-hidden="true">*</span></label>
                    <input type="text" id="name" name="name" maxlength="120" required value="{{ old('name', $part->exists ? $part->baseName() : '') }}" placeholder="Contoh: LCD iPhone 11">
                    @error('name') <p class="field-error">{{ $message }}</p> @enderror
                    @error('full_name') <p class="field-error">{{ $message }}</p> @enderror
                </div>

                <div class="form-field">
                    <label for="variant">Merek / kualitas</label>
                    <input type="text" id="variant" name="variant" maxlength="80" value="{{ old('variant', $part->variant) }}" placeholder="Contoh: GX Incell, Original, Vizz">
                    <p class="field-hint">Beda merek/kualitas = sparepart sendiri (stok &amp; harga modal terpisah). Kosongkan bila tidak ada.</p>
                    @error('variant') <p class="field-error">{{ $message }}</p> @enderror
                </div>
                <div class="form-field">
                    <label for="spare_part_category_id">Kategori <span aria-hidden="true">*</span></label>
                    <select id="spare_part_category_id" name="spare_part_category_id" required>
                        <option value="">— Pilih —</option>
                        @foreach ($categories as $category)
                            <option value="{{ $category->id }}" @selected((int) old('spare_part_category_id', $part->spare_part_category_id) === $category->id)>{{ $category->name }}</option>
                        @endforeach
                    </select>
                    @error('spare_part_category_id') <p class="field-error">{{ $message }}</p> @enderror
                </div>
                <div class="form-field">
                    <label for="sku">Kode / SKU (opsional)</label>
                    <input type="text" id="sku" name="sku" maxlength="50" value="{{ old('sku', $part->sku) }}">
                    @error('sku') <p class="field-error">{{ $message }}</p> @enderror
                </div>
                <div class="form-field">
                    <label for="min_stock">Stok minimum (peringatan)</label>
                    <input type="number" id="min_stock" name="min_stock" min="0" max="100000" required value="{{ old('min_stock', $part->min_stock) }}">
                    @error('min_stock') <p class="field-error">{{ $message }}</p> @enderror
                </div>
                <label class="check-field">
                    <input type="hidden" name="is_active" value="0">
                    <input type="checkbox" name="is_active" value="1" @checked(old('is_active', $part->is_active))> <span>Aktif (bisa dipilih di diagnosis)</span>
                </label>
                {{-- Harga katalog (CR-UJI-9): sama untuk semua toko; harga toko hanya untuk toko yang jual sparepart lepas. --}}
                @php($priceValue = fn (string $field) => old($field, $part->{$field} !== null ? number_format($part->{$field}, 0, ',', '.') : ''))
                <div class="form-field wide price-section">
                    <p class="field-label">HARGA (berlaku di semua toko)</p>
                    <div class="price-grid">
                        <div class="form-field">
                            <label for="cost_price">Harga modal</label>
                            <div class="rp-input"><span>Rp</span><input type="text" inputmode="numeric" id="cost_price" name="cost_price" maxlength="15" value="{{ $priceValue('cost_price') }}" placeholder="0"></div>
                            @error('cost_price') <p class="field-error">{{ $message }}</p> @enderror
                        </div>
                        <div class="form-field">
                            <label for="install_price">Harga pasang (normal)</label>
                            <div class="rp-input"><span>Rp</span><input type="text" inputmode="numeric" id="install_price" name="install_price" maxlength="15" value="{{ $priceValue('install_price') }}" placeholder="0"></div>
                            <p class="field-hint">Harga ke pelanggan, sudah termasuk pasang.</p>
                            @error('install_price') <p class="field-error">{{ $message }}</p> @enderror
                        </div>
                        <div class="form-field">
                            <label for="install_price_min">Harga pasang terendah</label>
                            <div class="rp-input"><span>Rp</span><input type="text" inputmode="numeric" id="install_price_min" name="install_price_min" maxlength="15" value="{{ $priceValue('install_price_min') }}" placeholder="0"></div>
                            <p class="field-hint">Batas bawah kalau pelanggan menawar. Kosongkan bila tidak ada.</p>
                            @error('install_price_min') <p class="field-error">{{ $message }}</p> @enderror
                        </div>
                        @if ($ws->showsShopPrice())
                            <div class="form-field">
                                <label for="shop_price">Harga toko (jual sparepart lepas)</label>
                                <div class="rp-input"><span>Rp</span><input type="text" inputmode="numeric" id="shop_price" name="shop_price" maxlength="15" value="{{ $priceValue('shop_price') }}" placeholder="0"></div>
                                <p class="field-hint">Hanya dipakai toko ITC.</p>
                                @error('shop_price') <p class="field-error">{{ $message }}</p> @enderror
                            </div>
                        @endif
                    </div>
                    @if ($part->prices_updated_at)
                        <p class="form-hint">Harga terakhir diubah {{ $part->prices_updated_at->setTimezone(config('orders.number_timezone'))->locale('id')->translatedFormat('j M Y, H:i') }} WIB.</p>
                    @endif
                </div>

                <div class="form-field wide">
                    <label for="device_model_ids">Cocok untuk model HP (boleh lebih dari satu)</label>
                    @if ($deviceModels->isEmpty())
                        <p class="form-hint">Belum ada model HP. <a href="{{ $ws->route('master-sparepart') }}">Tambah di Kategori & Model HP</a>.</p>
                    @else
                        <select id="device_model_ids" name="device_model_ids[]" multiple size="6">
                            @foreach ($deviceModels as $model)
                                <option value="{{ $model->id }}" @selected(in_array($model->id, array_map('intval', (array) $chosen), true))>{{ $model->label() }}</option>
                            @endforeach
                        </select>
                        <p class="form-hint">Tahan Ctrl (atau Cmd) untuk memilih beberapa.</p>
                    @endif
                    @error('device_model_ids') <p class="field-error">{{ $message }}</p> @enderror
                    @error('device_model_ids.*') <p class="field-error">{{ $message }}</p> @enderror
                </div>
            </div>

            <button type="submit" class="customer-btn primary" style="margin-top:16px">{{ $editing ? 'Simpan Perubahan' : 'Simpan Sparepart' }}</button>
        </form>
    </section>

    </div>{{-- /page-narrow --}}

@endsection
