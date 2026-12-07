@extends($ws->layout())

@section('title', 'Edit Supplier')
@section('heading', 'Sparepart')

@section('content')

    @include('admin.sparepart._tabs')

    <div class="page-narrow">

    <section class="detail-head">
        <div>
            <a href="{{ $ws->route('supplier') }}" class="customer-back">← Supplier</a>
            <div class="detail-title"><h2>Edit {{ $supplier->name }}</h2></div>
        </div>
    </section>

    <section class="customers-card customer-form-card">
        <form method="POST" action="{{ $ws->route('supplier.update', $supplier) }}">
            @csrf @method('PUT')
            <div class="form-grid">
                <div class="form-field">
                    <label for="name">Nama <span aria-hidden="true">*</span></label>
                    <input type="text" id="name" name="name" maxlength="100" required value="{{ old('name', $supplier->name) }}">
                    @error('name') <p class="field-error">{{ $message }}</p> @enderror
                </div>
                <div class="form-field">
                    <label for="phone">No. telepon / WA</label>
                    <input type="text" id="phone" name="phone" maxlength="20" value="{{ old('phone', $supplier->phone) }}">
                    @error('phone') <p class="field-error">{{ $message }}</p> @enderror
                </div>
                <div class="form-field wide">
                    <label for="address">Alamat</label>
                    <input type="text" id="address" name="address" maxlength="255" value="{{ old('address', $supplier->address) }}">
                    @error('address') <p class="field-error">{{ $message }}</p> @enderror
                </div>
                <div class="form-field wide">
                    <label for="note">Catatan</label>
                    <textarea id="note" name="note" maxlength="500" rows="3">{{ old('note', $supplier->note) }}</textarea>
                    @error('note') <p class="field-error">{{ $message }}</p> @enderror
                </div>
            </div>
            <button type="submit" class="customer-btn primary" style="margin-top:16px">Simpan Perubahan</button>
        </form>
    </section>

    </div>{{-- /page-narrow --}}

@endsection
