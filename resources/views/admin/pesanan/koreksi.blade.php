@extends('admin.pesanan.layout')

@section('title', 'Koreksi '.$order->order_number)
@section('heading', 'Koreksi Data Penerimaan')

@section('content')

    <div class="page-narrow">

    <section class="detail-head">
        <div>
            <a href="{{ route('admin.pesanan.show', $order) }}" class="customer-back">← Detail Pesanan</a>
            <div class="detail-title"><h2>{{ $order->order_number }}</h2></div>
            <p>
                Hanya data perangkat dan kontak alternatif. Nomor nota, pelanggan, foto awal, PIN, status, dan
                prioritas tidak bisa dikoreksi di sini. Nilai lama tetap tersimpan di riwayat koreksi.
            </p>
        </div>
    </section>

    <section class="customers-card customer-form-card">
        <form method="POST" action="{{ route('admin.pesanan.koreksi.store', $order) }}" class="customer-form" novalidate>
            @csrf

            <div class="form-grid">
                <div class="form-field">
                    <label for="device_brand">Merek <span aria-hidden="true">*</span></label>
                    <input type="text" id="device_brand" name="device_brand" maxlength="100" required value="{{ old('device_brand', $order->device_brand) }}">
                    @error('device_brand') <p class="field-error">{{ $message }}</p> @enderror
                </div>
                <div class="form-field">
                    <label for="device_model">Model <span aria-hidden="true">*</span></label>
                    <input type="text" id="device_model" name="device_model" maxlength="100" required value="{{ old('device_model', $order->device_model) }}">
                    @error('device_model') <p class="field-error">{{ $message }}</p> @enderror
                </div>
                <div class="form-field wide">
                    <label for="initial_need">Kebutuhan awal <span aria-hidden="true">*</span></label>
                    <textarea id="initial_need" name="initial_need" rows="2" maxlength="2000" required>{{ old('initial_need', $order->initial_need) }}</textarea>
                    @error('initial_need') <p class="field-error">{{ $message }}</p> @enderror
                </div>
                <div class="form-field">
                    <label for="service_category_id">Kategori layanan</label>
                    <select id="service_category_id" name="service_category_id">
                        <option value="">— Tanpa kategori —</option>
                        @foreach ($categories as $category)
                            <option value="{{ $category['id'] }}" @selected((string) old('service_category_id', $order->service_category_id) === (string) $category['id'])>{{ $category['name'] }}</option>
                        @endforeach
                    </select>
                    @error('service_category_id') <p class="field-error">{{ $message }}</p> @enderror
                </div>
                <div class="form-field">
                    <label for="service_mode">Mode layanan</label>
                    <select id="service_mode" name="service_mode">
                        <option value="">— Tidak diisi —</option>
                        @foreach ($serviceModes as $mode)
                            <option value="{{ $mode->value }}" @selected(old('service_mode', $order->service_mode?->value) === $mode->value)>{{ $mode->label() }}</option>
                        @endforeach
                    </select>
                    @error('service_mode') <p class="field-error">{{ $message }}</p> @enderror
                </div>
                <div class="form-field wide">
                    <label for="complaint">Keluhan <span aria-hidden="true">*</span></label>
                    <textarea id="complaint" name="complaint" rows="3" maxlength="2000" required>{{ old('complaint', $order->complaint) }}</textarea>
                    @error('complaint') <p class="field-error">{{ $message }}</p> @enderror
                </div>
                <div class="form-field">
                    <label for="accessories">Kelengkapan <span aria-hidden="true">*</span></label>
                    <textarea id="accessories" name="accessories" rows="2" maxlength="1000" required>{{ old('accessories', $order->accessories) }}</textarea>
                    @error('accessories') <p class="field-error">{{ $message }}</p> @enderror
                </div>
                <div class="form-field">
                    <label for="physical_condition">Kondisi fisik <span aria-hidden="true">*</span></label>
                    <textarea id="physical_condition" name="physical_condition" rows="2" maxlength="1000" required>{{ old('physical_condition', $order->physical_condition) }}</textarea>
                    @error('physical_condition') <p class="field-error">{{ $message }}</p> @enderror
                </div>
                <div class="form-field">
                    <label for="alt_phone">Nomor alternatif</label>
                    <input type="tel" id="alt_phone" name="alt_phone" maxlength="20"
                           value="{{ old('alt_phone', $order->alt_phone ? \App\Support\WhatsApp\WhatsAppNumber::display($order->alt_phone) : '') }}">
                    @error('alt_phone') <p class="field-error">{{ $message }}</p> @enderror
                </div>
                <div class="form-field">
                    <label for="alt_contact_name">Nama kontak alternatif</label>
                    <input type="text" id="alt_contact_name" name="alt_contact_name" maxlength="100" value="{{ old('alt_contact_name', $order->alt_contact_name) }}">
                    @error('alt_contact_name') <p class="field-error">{{ $message }}</p> @enderror
                </div>
                <div class="form-field wide">
                    <label for="reason">Alasan koreksi <span aria-hidden="true">*</span></label>
                    <textarea id="reason" name="reason" rows="2" maxlength="1000" required placeholder="Mis. salah ketik model saat penerimaan">{{ old('reason') }}</textarea>
                    @error('reason') <p class="field-error">{{ $message }}</p> @enderror
                </div>
            </div>

            <div class="form-actions">
                <a href="{{ route('admin.pesanan.show', $order) }}" class="customer-btn ghost">Batal</a>
                <button type="submit" class="customer-btn primary">Simpan Koreksi</button>
            </div>
        </form>
    </section>

    </div>{{-- /page-narrow --}}

@endsection
