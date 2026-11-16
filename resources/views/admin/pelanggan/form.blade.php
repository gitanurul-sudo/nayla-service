@extends('admin.pelanggan.layout')

@php($editing = $customer->exists)

@section('title', $editing ? 'Edit Pelanggan' : 'Tambah Pelanggan')

@section('content')

    <section class="customers-heading">
        <a href="{{ $editing ? route('admin.pelanggan.show', $customer) : route('admin.pelanggan') }}" class="customer-back">
            ← Kembali
        </a>
        <p class="eyebrow">{{ $editing ? 'EDIT DATA' : 'PELANGGAN BARU' }}</p>
        <h2>{{ $editing ? 'Edit Pelanggan' : 'Tambah Pelanggan' }}</h2>
        <p class="customers-description">
            Nomor telepon boleh sama dengan pelanggan lain (misalnya anggota keluarga).
        </p>
    </section>

    <section class="customers-card customer-form-card">
        <form method="POST"
              action="{{ $editing ? route('admin.pelanggan.update', $customer) : route('admin.pelanggan.store') }}"
              class="customer-form"
              novalidate>
            @csrf
            @if ($editing)
                @method('PUT')
            @endif

            <div class="form-field">
                <label for="name">Nama Pelanggan <span aria-hidden="true">*</span></label>
                <input type="text" id="name" name="name" maxlength="100" required
                       value="{{ old('name', $customer->name) }}"
                       @error('name') aria-invalid="true" aria-describedby="name-error" @enderror>
                @error('name')
                    <p class="field-error" id="name-error">{{ $message }}</p>
                @enderror
            </div>

            <div class="form-field">
                <label for="phone">Nomor Telepon / WhatsApp <span aria-hidden="true">*</span></label>
                <input type="tel" id="phone" name="phone" maxlength="20" required inputmode="tel"
                       placeholder="0812 3456 7890"
                       value="{{ old('phone', $customer->phone) }}"
                       @error('phone') aria-invalid="true" aria-describedby="phone-error" @enderror>
                @error('phone')
                    <p class="field-error" id="phone-error">{{ $message }}</p>
                @enderror
            </div>

            <div class="form-field">
                <label for="address">Alamat <span class="optional">(opsional)</span></label>
                <textarea id="address" name="address" rows="3" maxlength="500"
                          @error('address') aria-invalid="true" aria-describedby="address-error" @enderror>{{ old('address', $customer->address) }}</textarea>
                @error('address')
                    <p class="field-error" id="address-error">{{ $message }}</p>
                @enderror
            </div>

            <div class="form-actions">
                <a href="{{ $editing ? route('admin.pelanggan.show', $customer) : route('admin.pelanggan') }}" class="customer-btn ghost">Batal</a>
                <button type="submit" class="customer-btn primary">
                    {{ $editing ? 'Simpan Perubahan' : 'Simpan Pelanggan' }}
                </button>
            </div>
        </form>
    </section>

@endsection
