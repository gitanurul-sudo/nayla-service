@extends('admin.pesanan.layout')

@section('title', 'Terima Pesanan')
@section('heading', 'Terima Pesanan')

@section('content')

    <div class="page-narrow">

    <section class="detail-head">
        <div>
            <a href="{{ route('admin.pesanan') }}" class="customer-back">← Daftar Pesanan</a>
            <ol class="intake-steps" aria-label="Langkah penerimaan">
                <li @class(['is-current' => ! $phone, 'is-done' => (bool) $phone])><span>1</span> Cari WhatsApp</li>
                <li @class(['is-current' => $phone && ! $showForm, 'is-done' => $showForm])><span>2</span> Pilih profil</li>
                <li @class(['is-current' => $showForm])><span>3</span> Data perangkat</li>
            </ol>
        </div>
    </section>

    {{-- LANGKAH 1: cari nomor WhatsApp --}}
    <section class="customers-card customer-form-card">
        <form method="GET" action="{{ route('admin.pesanan.create') }}" class="lookup-form">
            <div class="form-field">
                <label for="wa">Nomor WhatsApp pelanggan</label>
                <input type="tel" id="wa" name="wa" maxlength="20" inputmode="tel" required
                       placeholder="0812 3456 7890" value="{{ $rawPhone }}"
                       @if ($phoneInvalid) aria-invalid="true" aria-describedby="wa-error" @endif>
                @if ($phoneInvalid)
                    <p class="field-error" id="wa-error">{{ \App\Support\WhatsApp\WhatsAppNumber::INVALID_MESSAGE }}</p>
                @endif
            </div>
            <button type="submit" class="customer-btn primary">Cari Profil</button>
        </form>
    </section>

    {{-- LANGKAH 2: semua profil dengan nomor itu (tanpa auto-link, AC-06) --}}
    @if ($phone)
        <section class="customers-card customer-form-card">
            <p class="field-label">PROFIL DENGAN NOMOR {{ \App\Support\WhatsApp\WhatsAppNumber::display($phone) }}</p>

            @if ($candidates->isEmpty())
                <p class="customers-description">Belum ada profil dengan nomor ini.</p>
            @else
                <div class="candidate-list">
                    @foreach ($candidates as $candidate)
                        <article @class(['candidate-card', 'is-selected' => $selected?->id === $candidate->id])>
                            <div>
                                <h3>{{ $candidate->name }}</h3>
                                @include('admin.pesanan.partials.summary', ['s' => $summaries[$candidate->id]])
                            </div>
                            @if ($selected?->id === $candidate->id)
                                <span class="customer-status">Dipilih</span>
                            @else
                                <a href="{{ route('admin.pesanan.create', ['wa' => $phone, 'customer' => $candidate->id]) }}"
                                   class="customer-btn ghost small">Pilih profil ini</a>
                            @endif
                        </article>
                    @endforeach
                </div>
            @endif

            @unless ($isNew)
                <p class="form-hint" style="margin-top:14px">
                    <a href="{{ route('admin.pesanan.create', ['wa' => $phone, 'baru' => 1]) }}" class="customer-btn ghost small">
                        + Buat profil baru dengan nomor ini
                    </a>
                </p>
            @endunless
        </section>
    @endif

    {{-- 10 riwayat terbaru profil terpilih (H2, AC-27) --}}
    @if ($selected)
        <section class="customers-card customer-form-card">
            <p class="field-label">10 RIWAYAT TERBARU DI CABANG INI · {{ $selected->name }}</p>
            @include('admin.pesanan.partials.history-table', ['orders' => $history])
            <p style="margin-top:12px">
                <a href="{{ route('admin.pelanggan.riwayat', $selected->id) }}" class="customer-btn ghost small" target="_blank" rel="noopener">
                    Lihat Semua Riwayat
                </a>
            </p>

            {{-- Slice 9B (OD-09 3a): klaim garansi dari nota cabang mana pun milik pelanggan ini. --}}
            @unless ($warrantyOf)
                <form method="GET" action="{{ route('admin.pesanan.create') }}" class="lookup-form" style="margin-top:12px" data-warranty-lookup>
                    <input type="hidden" name="wa" value="{{ $rawPhone }}">
                    <input type="hidden" name="customer" value="{{ $selected->id }}">
                    <label for="garansi_nota" class="sr-only">Nomor nota asal</label>
                    <input type="text" id="garansi_nota" name="garansi_nota" maxlength="30" value="{{ $warrantyNumber }}"
                           placeholder="Klaim garansi: nomor nota asal (cabang mana pun)"
                           @if ($warrantyNotFound) aria-invalid="true" aria-describedby="garansi-nota-error" @endif>
                    <button type="submit" class="customer-btn ghost">Cari Nota</button>
                </form>
                @if ($warrantyNotFound)
                    <p class="field-error" id="garansi-nota-error">Nota {{ $warrantyNumber }} tidak ditemukan untuk pelanggan ini, belum Selesai, atau nota klaim.</p>
                @endif
            @endunless
        </section>
    @endif

    {{-- LANGKAH 3: data perangkat --}}
    @if ($showForm)
        <section class="customers-card customer-form-card">
            @if ($errors->any())
                <div class="customer-alert" role="alert">Periksa kembali isian yang ditandai.</div>
            @endif

            <form method="POST" action="{{ route('admin.pesanan.store') }}" enctype="multipart/form-data"
                  class="customer-form" id="intakeForm" novalidate>
                @csrf
                <input type="hidden" name="submission_token" value="{{ $submissionToken }}">
                <input type="hidden" name="lookup_phone" value="{{ $phone }}">
                @error('submission_token') <p class="field-error">{{ $message }}</p> @enderror

                @if ($selected)
                    <input type="hidden" name="customer_id" value="{{ $selected->id }}">
                    <p class="customers-description">Pelanggan: <strong>{{ $selected->name }}</strong> · {{ $selected->displayPhone() }}</p>
                @else
                    <p class="form-section-title">PROFIL BARU</p>
                    <div class="form-grid">
                        <div class="form-field">
                            <label for="new_customer_name">Nama pelanggan <span aria-hidden="true">*</span></label>
                            <input type="text" id="new_customer_name" name="new_customer_name" maxlength="100" required
                                   value="{{ old('new_customer_name') }}" @error('new_customer_name') aria-invalid="true" @enderror>
                            @error('new_customer_name') <p class="field-error">{{ $message }}</p> @enderror
                        </div>
                        <div class="form-field">
                            <label for="new_customer_phone">Nomor WhatsApp <span aria-hidden="true">*</span></label>
                            <input type="tel" id="new_customer_phone" name="new_customer_phone" maxlength="20" required readonly
                                   value="{{ old('new_customer_phone', \App\Support\WhatsApp\WhatsAppNumber::display($phone)) }}">
                            @error('new_customer_phone') <p class="field-error">{{ $message }}</p> @enderror
                        </div>
                    </div>

                    @if ($candidates->isNotEmpty())
                        <div class="shared-phone-warning" role="alert">
                            <p class="field-error">Nomor ini sudah dipakai {{ $candidates->count() }} profil lain (lihat daftar di atas).</p>
                            @error('confirm_shared_phone') <p class="field-error">{{ $message }}</p> @enderror
                            <label class="shared-phone-confirm">
                                <input type="checkbox" name="confirm_shared_phone" value="{{ $phone }}" @checked(old('confirm_shared_phone') === $phone)>
                                Saya sudah memastikan ini orang yang berbeda dan tetap membuat profil baru.
                            </label>
                        </div>
                    @endif
                @endif

                @if ($warrantyOf)
                    {{-- Slice 7B: klaim garansi; item & klaim ke-N diisi modul Warranties (view composer). --}}
                    <input type="hidden" name="warranty_of_order_id" value="{{ $warrantyOf->id }}">
                    @include('warranties.intake-claim', ['warrantyOf' => $warrantyOf])
                @endif

                <p class="form-section-title">PERANGKAT</p>
                @include('inventory.device-model-options')
                <div class="form-grid">
                    <div class="form-field wide device-picker" data-device-picker>
                        <label for="device_search">Cari model HP</label>
                        <div class="device-picker-box">
                            <i data-lucide="search" aria-hidden="true"></i>
                            <input type="search" id="device_search" autocomplete="off" placeholder="Ketik merek atau model, contoh: a52, iphone 11, redmi note 10"
                                   role="combobox" aria-expanded="false" aria-controls="deviceSearchList" aria-autocomplete="list">
                            <ul class="device-picker-list" id="deviceSearchList" role="listbox" hidden></ul>
                        </div>
                        <p class="field-hint">Pilih dari daftar untuk mengisi Merek &amp; Model otomatis. Tidak ada di daftar? Ketik langsung di kolom Merek dan Model.</p>
                    </div>
                    <div class="form-field">
                        <label for="device_brand">Merek <span aria-hidden="true">*</span></label>
                        <input type="text" id="device_brand" name="device_brand" maxlength="100" required value="{{ old('device_brand', $warrantyOf?->device_brand) }}">
                        @error('device_brand') <p class="field-error">{{ $message }}</p> @enderror
                    </div>
                    <div class="form-field">
                        <label for="device_model">Model <span aria-hidden="true">*</span></label>
                        <input type="text" id="device_model" name="device_model" maxlength="100" required value="{{ old('device_model', $warrantyOf?->device_model) }}">
                        @error('device_model') <p class="field-error">{{ $message }}</p> @enderror
                    </div>
                    @if ($categories !== [])
                    <div class="form-field">
                        <label for="service_category_id">Kategori layanan <span aria-hidden="true">*</span></label>
                        <select id="service_category_id" name="service_category_id" required>
                            <option value="">— Pilih kategori —</option>
                            @foreach ($categories as $category)
                                <option value="{{ $category['id'] }}" @selected((string) old('service_category_id') === (string) $category['id'])>{{ $category['name'] }}</option>
                            @endforeach
                        </select>
                        @error('service_category_id') <p class="field-error">{{ $message }}</p> @enderror
                    </div>
                    @endif
                    <div class="form-field">
                        <label for="service_mode">Mode layanan <span aria-hidden="true">*</span></label>
                        <select id="service_mode" name="service_mode" required>
                            <option value="">— Pilih mode —</option>
                            @foreach ($serviceModes as $mode)
                                <option value="{{ $mode->value }}" @selected(old('service_mode') === $mode->value)>{{ $mode->label() }}</option>
                            @endforeach
                        </select>
                        @error('service_mode') <p class="field-error">{{ $message }}</p> @enderror
                    </div>
                    <div class="form-field wide">
                        <label for="complaint">Keluhan <span aria-hidden="true">*</span></label>
                        <textarea id="complaint" name="complaint" rows="3" maxlength="2000" required>{{ old('complaint') }}</textarea>
                        @error('complaint') <p class="field-error">{{ $message }}</p> @enderror
                    </div>
                    <div class="form-field">
                        <label for="accessories">Kelengkapan <span aria-hidden="true">*</span></label>
                        <textarea id="accessories" name="accessories" rows="2" maxlength="1000" required placeholder="Charger, case, SIM… atau &quot;tidak ada&quot;">{{ old('accessories') }}</textarea>
                        @error('accessories') <p class="field-error">{{ $message }}</p> @enderror
                    </div>
                    <div class="form-field">
                        <label for="physical_condition">Kondisi fisik <span aria-hidden="true">*</span></label>
                        <textarea id="physical_condition" name="physical_condition" rows="2" maxlength="1000" required placeholder="Lecet, retak, penyok… atau &quot;mulus&quot;">{{ old('physical_condition') }}</textarea>
                        @error('physical_condition') <p class="field-error">{{ $message }}</p> @enderror
                    </div>
                    <div class="form-field">
                        <label for="priority">Prioritas</label>
                        <select id="priority" name="priority">
                            @foreach ($priorities as $priority)
                                <option value="{{ $priority->value }}" @selected(old('priority', 'normal') === $priority->value)>{{ $priority->label() }}</option>
                            @endforeach
                        </select>
                        @error('priority') <p class="field-error">{{ $message }}</p> @enderror
                    </div>
                </div>

                <p class="form-section-title">AKSES PERANGKAT</p>
                <div class="form-grid">
                    <div class="form-field">
                        <label for="device_access_method">Cara akses <span aria-hidden="true">*</span></label>
                        <select id="device_access_method" name="device_access_method" required>
                            <option value="">— Pilih —</option>
                            @foreach ($accessMethods as $method)
                                <option value="{{ $method->value }}" data-secret="{{ $method->requiresSecret() ? '1' : '0' }}"
                                        @selected(old('device_access_method') === $method->value)>{{ $method->label() }}</option>
                            @endforeach
                        </select>
                        @error('device_access_method') <p class="field-error">{{ $message }}</p> @enderror
                    </div>
                    <div class="form-field secret-field" id="secretField">
                        <label for="device_access_secret">PIN / password / pola</label>
                        {{-- Nilai tidak pernah diisi ulang dari session (dontFlash, G1). --}}
                        <div class="secret-input">
                            <input type="password" id="device_access_secret" name="device_access_secret" maxlength="255" autocomplete="off">
                            <button type="button" class="secret-toggle" id="secretToggle" aria-pressed="false" aria-label="Tampilkan isian">
                                <i data-lucide="eye"></i>
                            </button>
                        </div>
                        <p class="form-hint" id="secretHint">Disimpan terenkripsi.</p>
                        @if ($errors->any() && ! $errors->has('device_access_secret'))
                            <p class="form-hint secret-refill">Demi keamanan, isian ini dikosongkan setiap ada error. Isi lagi sebelum simpan.</p>
                        @endif
                        @error('device_access_secret') <p class="field-error">{{ $message }}</p> @enderror
                    </div>
                </div>

                <p class="form-section-title">KONTAK ALTERNATIF (OPSIONAL)</p>
                <div class="form-grid">
                    <div class="form-field">
                        <label for="alt_phone">Nomor alternatif</label>
                        <input type="tel" id="alt_phone" name="alt_phone" maxlength="20" inputmode="tel" value="{{ old('alt_phone') }}">
                        @error('alt_phone') <p class="field-error">{{ $message }}</p> @enderror
                    </div>
                    <div class="form-field">
                        <label for="alt_contact_name">Nama kontak alternatif</label>
                        <input type="text" id="alt_contact_name" name="alt_contact_name" maxlength="100" value="{{ old('alt_contact_name') }}">
                        @error('alt_contact_name') <p class="field-error">{{ $message }}</p> @enderror
                    </div>
                </div>

                <p class="form-section-title">FOTO PENERIMAAN</p>
                <div class="form-field">
                    <label for="photos">Foto 0–5 (JPG/PNG, maks 5 MB per foto) <span class="optional">(opsional)</span></label>
                    <input type="file" id="photos" name="photos[]" accept="image/jpeg,image/png" multiple>
                    <p class="form-hint">Boleh dilewati saat toko ramai. Foto bisa ditambah nanti di halaman detail pesanan.</p>
                    @error('photos') <p class="field-error">{{ $message }}</p> @enderror
                    @foreach ($errors->get('photos.*') as $messages)
                        <p class="field-error">{{ $messages[0] }}</p>
                    @endforeach
                    @if ($errors->any())
                        <p class="form-hint">Pilih ulang foto setelah memperbaiki isian.</p>
                    @endif
                </div>

                <div class="form-actions">
                    <a href="{{ route('admin.pesanan') }}" class="customer-btn ghost">Batal</a>
                    <button type="submit" class="customer-btn primary" id="intakeSubmit">Simpan Pesanan</button>
                </div>
            </form>
        </section>
    @endif

    </div>{{-- /page-narrow --}}

@endsection

@push('scripts')
<script @nonce>
document.addEventListener('DOMContentLoaded', function () {
    const form = document.getElementById('intakeForm');
    if (!form) return;

    const method = document.getElementById('device_access_method');
    const secretField = document.getElementById('secretField');
    const secretInput = document.getElementById('device_access_secret');

    const secretHint = document.getElementById('secretHint');
    const secretToggle = document.getElementById('secretToggle');
    const secretHelp = {
        pin: ['Angka saja, 4–16 digit. Contoh: 123456.', 'numeric', 'Contoh: 123456'],
        password: ['Ketik persis, huruf besar/kecil berpengaruh.', 'text', 'Password HP'],
        pola: ['Urutan titik dari kiri atas: 1 2 3 / 4 5 6 / 7 8 9. Ketik 1596 atau 1-5-9-6.', 'numeric', 'Contoh: 1596'],
    };

    function syncSecret() {
        const option = method.options[method.selectedIndex];
        const needsSecret = option && option.dataset.secret === '1';
        secretField.hidden = !needsSecret;
        if (!needsSecret) secretInput.value = '';
        const help = secretHelp[method.value];
        if (help) {
            secretHint.textContent = help[0] + ' Disimpan terenkripsi.';
            secretInput.inputMode = help[1];
            secretInput.placeholder = help[2];
        }
    }

    secretToggle.addEventListener('click', function () {
        const show = secretInput.type === 'password';
        secretInput.type = show ? 'text' : 'password';
        secretToggle.setAttribute('aria-pressed', show ? 'true' : 'false');
        secretToggle.setAttribute('aria-label', show ? 'Sembunyikan isian' : 'Tampilkan isian');
    });

    method.addEventListener('change', syncSecret);
    syncSecret();

    // Cari model HP -> isi Merek & Model. Semua kata harus cocok ("note 10 redmi"), maks 40 hasil.
    const picker = form.querySelector('[data-device-picker]');
    const source = document.getElementById('deviceModelOptions');
    if (picker && source) {
        const models = JSON.parse(source.dataset.models || '[]').map(function (m) {
            return { brand: m[0], name: m[1], label: m[0] + ' ' + m[1], key: (m[0] + ' ' + m[1]).toLowerCase() };
        });
        const search = document.getElementById('device_search');
        const list = document.getElementById('deviceSearchList');
        const brandInput = document.getElementById('device_brand');
        const modelInput = document.getElementById('device_model');
        let shown = [];
        let active = -1;

        function close() { list.hidden = true; search.setAttribute('aria-expanded', 'false'); search.removeAttribute('aria-activedescendant'); active = -1; }
        function highlight(i) {
            active = i;
            Array.from(list.children).forEach(function (li, k) {
                li.classList.toggle('is-active', k === i);
                li.setAttribute('aria-selected', k === i ? 'true' : 'false');
                if (k === i) { li.scrollIntoView({ block: 'nearest' }); search.setAttribute('aria-activedescendant', li.id); }
            });
        }
        function render() {
            const words = search.value.toLowerCase().trim().split(/\s+/).filter(Boolean);
            list.innerHTML = '';
            if (!words.length) { close(); return; }
            shown = models.filter(function (m) { return words.every(function (w) { return m.key.indexOf(w) !== -1; }); })
                .sort(function (a, b) { return a.label.length - b.label.length; }).slice(0, 40);
            if (!shown.length) {
                const empty = document.createElement('li');
                empty.className = 'device-picker-empty';
                empty.textContent = 'Tidak ada di daftar, isi Merek & Model manual di bawah.';
                list.appendChild(empty);
            }
            shown.forEach(function (m, k) {
                const li = document.createElement('li');
                li.setAttribute('role', 'option');
                li.id = 'deviceOption' + k;
                const brand = document.createElement('span');
                brand.className = 'device-picker-brand';
                brand.textContent = m.brand;
                li.appendChild(brand);
                li.appendChild(document.createTextNode(' ' + m.name));
                li.addEventListener('mousedown', function (e) { e.preventDefault(); choose(k); });
                list.appendChild(li);
            });
            list.hidden = false;
            search.setAttribute('aria-expanded', 'true');
            highlight(shown.length ? 0 : -1);
        }
        function choose(k) {
            const m = shown[k];
            if (!m) return;
            brandInput.value = m.brand;
            modelInput.value = m.name;
            search.value = m.label;
            close();
            [brandInput, modelInput].forEach(function (el) { el.classList.add('is-filled'); setTimeout(function () { el.classList.remove('is-filled'); }, 900); });
        }

        search.addEventListener('input', render);
        search.addEventListener('focus', function () { if (search.value) render(); });
        search.addEventListener('blur', close);
        search.addEventListener('keydown', function (e) {
            if (list.hidden && e.key !== 'ArrowDown') return;
            if (e.key === 'ArrowDown') { e.preventDefault(); if (list.hidden) render(); else highlight(Math.min(active + 1, shown.length - 1)); }
            else if (e.key === 'ArrowUp') { e.preventDefault(); highlight(Math.max(active - 1, 0)); }
            else if (e.key === 'Enter') { e.preventDefault(); choose(active); }
            else if (e.key === 'Escape') { close(); }
        });
    }

    // Cegah klik ganda; token tetap menjaga dari pesanan ganda di server (§16.15).
    form.addEventListener('submit', function () {
        const button = document.getElementById('intakeSubmit');
        button.disabled = true;
        button.textContent = 'Menyimpan…';
    });
});
</script>
@endpush
