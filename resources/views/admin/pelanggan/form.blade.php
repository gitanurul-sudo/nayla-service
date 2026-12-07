@extends('admin.pelanggan.layout')

@php($editing = $customer->exists)

@section('title', $editing ? 'Edit Pelanggan' : 'Tambah Pelanggan')

@section('content')

    <div class="page-narrow">

    <section class="detail-head">
        <div>
            <a href="{{ $editing ? route('admin.pelanggan.show', $customer) : route('admin.pelanggan') }}" class="customer-back">← Kembali</a>
            <div class="detail-title"><h2>{{ $editing ? $customer->name : 'Pelanggan Baru' }}</h2></div>
            <p>
                Hanya nomor HP/seluler Indonesia berawalan 08, 62, atau +62 (contoh 0812 3456 7890); nomor
                telepon tetap dan nomor luar negeri tidak diterima. Nomor boleh sama dengan pelanggan lain
                (misalnya anggota keluarga), tetapi perlu dikonfirmasi.
            </p>
        </div>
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
                       value="{{ old('phone', $customer->exists ? $customer->displayPhone() : '') }}"
                       @error('phone') aria-invalid="true" aria-describedby="phone-error" @enderror>
                @error('phone')
                    <p class="field-error" id="phone-error">{{ $message }}</p>
                @enderror
            </div>

            @error('confirm_shared_phone')
                <div class="shared-phone-warning" role="alert">
                    <p class="field-error" id="confirm-shared-phone-error">{{ $message }}</p>

                    @if ($sharedPhoneMatches->isNotEmpty())
                        <p class="shared-phone-intro">Profil yang memakai nomor ini:</p>
                        <ul class="shared-phone-list">
                            @foreach ($sharedPhoneMatches as $match)
                                <li>
                                    <a href="{{ route('admin.pelanggan.show', $match) }}" target="_blank" rel="noopener">{{ $match->name }}</a>
                                    <span>{{ $match->displayPhone() }}</span>
                                </li>
                            @endforeach
                        </ul>
                    @endif

                    @if ($sharedPhone !== null)
                        <label class="shared-phone-confirm">
                            <input type="checkbox" name="confirm_shared_phone" value="{{ $sharedPhone }}"
                                   aria-describedby="confirm-shared-phone-error">
                            Saya sudah memastikan ini orang yang berbeda dan tetap menyimpan nomor ini.
                        </label>
                    @endif
                </div>
            @enderror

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

    </div>{{-- /page-narrow --}}

@endsection
