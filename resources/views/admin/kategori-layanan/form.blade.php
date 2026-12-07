@extends('admin.kategori-layanan.layout')

@php($editing = $category->exists)

@section('title', $editing ? 'Edit Kategori Layanan' : 'Tambah Kategori Layanan')

@section('content')

    <div class="page-narrow">

    <section class="detail-head">
        <div>
            <a href="{{ route('admin.kategori-layanan') }}" class="customer-back">← Kembali</a>
            <div class="detail-title"><h2>{{ $editing ? 'Edit Kategori Layanan' : 'Tambah Kategori Layanan' }}</h2></div>
            <p>Nama kategori harus unik, termasuk terhadap kategori yang sudah dinonaktifkan.
                @unless ($editing)
                Kategori baru langsung aktif.
                @endunless</p>
        </div>
    </section>

    <section class="customers-card customer-form-card">
        <form method="POST"
              action="{{ $editing ? route('admin.kategori-layanan.update', $category) : route('admin.kategori-layanan.store') }}"
              class="customer-form"
              novalidate>
            @csrf
            @if ($editing)
                @method('PUT')
            @endif

            <div class="form-field">
                <label for="name">Nama Kategori <span aria-hidden="true">*</span></label>
                <input type="text" id="name" name="name" maxlength="100" required
                       value="{{ old('name', $category->name) }}"
                       @error('name') aria-invalid="true" aria-describedby="name-error" @enderror>
                @error('name')
                    <p class="field-error" id="name-error">{{ $message }}</p>
                @enderror
            </div>

            <div class="form-actions">
                <a href="{{ route('admin.kategori-layanan') }}" class="customer-btn ghost">Batal</a>
                <button type="submit" class="customer-btn primary">
                    {{ $editing ? 'Simpan Perubahan' : 'Simpan Kategori' }}
                </button>
            </div>
        </form>
    </section>

    </div>{{-- /page-narrow --}}

@endsection
