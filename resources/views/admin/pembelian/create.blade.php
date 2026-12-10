@extends($ws->layout())

@section('title', 'Catat Stok Masuk')
@section('heading', 'Sparepart')

@section('content')

    @include('admin.sparepart._tabs')

    <div class="page-narrow">

    <section class="detail-head">
        <div>
            <a href="{{ $ws->route('pembelian') }}" class="customer-back">← Stok Masuk</a>
            <div class="detail-title"><h2>Catat Stok Masuk</h2></div>
            <p>Untuk belanja stok rutin maupun beli mendadak. Stok toko ini bertambah saat disimpan, dan harga beli otomatis jadi Modal di katalog (semua toko).</p>
        </div>
    </section>

    @if ($errors->any())
        <div class="customer-alert" role="alert">{{ $errors->first() }}</div>
    @endif

    {{--
        Form stok masuk (§14.4.3; dirapikan CR-UJI-10): cari sparepart → klik untuk menambah baris →
        atur jumlah dengan − / + atau ketik langsung. Baris dirender di browser dari daftar JSON;
        nama field tetap items[i][spare_part_id|quantity|unit_cost].
    --}}
    <form method="POST" action="{{ $ws->route('pembelian.store') }}" id="purchase-form" class="stockin">
        @csrf
        <input type="hidden" name="submission_token" value="{{ old('submission_token', $token) }}">

        <section class="customers-card customer-form-card">
            <p class="field-label">NOTA PEMBELIAN</p>
            <div class="form-grid stockin-head">
                <div class="form-field">
                    <label for="supplier_id">Supplier</label>
                    <select id="supplier_id" name="supplier_id">
                        <option value="">— Tanpa supplier —</option>
                        @foreach ($suppliers as $supplier)
                            <option value="{{ $supplier->id }}" @selected((int) old('supplier_id') === $supplier->id)>{{ $supplier->name }}</option>
                        @endforeach
                    </select>
                    <p class="form-hint">Belum ada? <a href="{{ $ws->route('supplier') }}">Tambah supplier</a>.</p>
                </div>
                <div class="form-field">
                    <label for="supplier_invoice">No. nota supplier</label>
                    <input type="text" id="supplier_invoice" name="supplier_invoice" maxlength="100" value="{{ old('supplier_invoice') }}" placeholder="Boleh kosong">
                </div>
                <div class="form-field">
                    <label for="purchased_on">Tanggal beli <span aria-hidden="true">*</span></label>
                    <input type="date" id="purchased_on" name="purchased_on" required max="{{ $today }}" value="{{ old('purchased_on', $today) }}">
                    @error('purchased_on') <p class="field-error">{{ $message }}</p> @enderror
                </div>
            </div>
            <details class="stockin-order" @if (old('order_number', $orderNumber)) open @endif>
                <summary>Dibeli khusus untuk satu pesanan? (opsional)</summary>
                <div class="form-field">
                    <label for="order_number">No. nota pesanan</label>
                    <input type="text" id="order_number" name="order_number" maxlength="30" value="{{ old('order_number', $orderNumber) }}" placeholder="NS01-2612-0005">
                    <p class="form-hint">Kosongkan untuk belanja stok biasa.</p>
                    @error('order_number') <p class="field-error">{{ $message }}</p> @enderror
                </div>
            </details>
        </section>

        <section class="customers-card customer-form-card">
            <p class="field-label">PILIH BARANG</p>
            <div class="catalog-filter stockin-filter">
                <span class="catalog-filter-label">Kategori</span>
                <div class="catalog-chips" role="group" aria-label="Kategori sparepart" data-filter-group="category">
                    <button type="button" class="status-chip is-active" data-filter="">Semua</button>
                    @foreach ($categoryTabs as $tab)
                        <button type="button" class="status-chip" data-filter="{{ $tab['id'] }}">{{ $tab['name'] }} <span class="chip-count">{{ $tab['count'] }}</span></button>
                    @endforeach
                </div>
                <span class="catalog-filter-label">Merek HP</span>
                <div class="catalog-chips" role="group" aria-label="Merek HP" data-filter-group="brand">
                    <button type="button" class="status-chip is-active" data-filter="">Semua</button>
                    @foreach ($brandTabs as $tab)
                        <button type="button" class="status-chip" data-filter="{{ $tab['name'] }}">{{ $tab['name'] }} <span class="chip-count">{{ $tab['count'] }}</span></button>
                    @endforeach
                </div>
            </div>
            <div class="stockin-search">
                <i data-lucide="search" aria-hidden="true"></i>
                <input type="search" id="part-search" placeholder="Ketik nama / tipe HP: lcd iphone 11, batre a15…" autocomplete="off"
                       aria-controls="part-results" aria-label="Cari sparepart untuk ditambahkan">
            </div>
            <ul id="part-results" class="stockin-picker" role="listbox" aria-label="Hasil pencarian sparepart"></ul>
            <p class="stockin-picker-note" id="part-results-note"></p>
        </section>

        <section class="customers-card customer-form-card">
            <p class="field-label">BARANG MASUK</p>
            <div class="stockin-head-row" aria-hidden="true">
                <span>Barang</span><span>Kualitas</span><span>Jumlah</span><span>Harga beli / pcs</span><span class="num">Subtotal</span><span></span>
            </div>
            <div class="stockin-list" id="purchase-rows" aria-live="polite"></div>
            <p class="stockin-empty" id="purchase-empty">Belum ada barang. Pilih kategori/merek atau ketik di kotak cari, lalu klik barangnya.</p>

            <div class="stockin-total">
                <span><strong id="purchase-count">0</strong> barang · <strong id="purchase-qty">0</strong> pcs</span>
                <span>Total <strong id="purchase-total">Rp 0</strong></span>
            </div>
        </section>

        <section class="customers-card customer-form-card">
            <div class="form-field wide">
                <label for="note">Catatan</label>
                <textarea id="note" name="note" maxlength="500" rows="2" placeholder="Opsional">{{ old('note') }}</textarea>
            </div>
            <button type="submit" class="customer-btn primary" style="margin-top:12px" data-submit>Simpan Stok Masuk</button>
        </section>
    </form>

    <template id="purchase-row">
        <div class="stockin-row" data-row>
            <input type="hidden" data-field="spare_part_id">
            <div class="stockin-name">
                <strong data-name></strong>
                <span class="cell-sub" data-stock></span>
            </div>
            <span class="stockin-quality" data-variant></span>
            <div class="stockin-qty" role="group" aria-label="Jumlah">
                <button type="button" class="qty-btn" data-step="-1" aria-label="Kurangi">−</button>
                <input type="number" min="1" max="100000" inputmode="numeric" data-field="quantity" aria-label="Jumlah">
                <button type="button" class="qty-btn" data-step="1" aria-label="Tambah">+</button>
            </div>
            <span class="rp-input stockin-cost"><span>Rp</span><input type="text" inputmode="numeric" maxlength="15" data-field="unit_cost" placeholder="0" autocomplete="off" aria-label="Harga beli per pcs"></span>
            <strong class="stockin-subtotal" data-subtotal>Rp 0</strong>
            <button type="button" class="stockin-remove" data-remove aria-label="Hapus baris"><i data-lucide="x" aria-hidden="true"></i></button>
        </div>
    </template>

    <script type="application/json" @nonce id="purchase-parts">@json($parts)</script>
    @php($initial = ['items' => array_values((array) old('items', [])), 'preselect' => $preselect, 'max' => $maxItems, 'aliases' => $aliases, 'variantUrl' => $ws->route('sparepart.kualitas', ['sparePart' => 0])])
    <script type="application/json" @nonce id="purchase-initial">@json($initial)</script>

    <script @nonce>
        (() => {
            const parts = JSON.parse(document.getElementById('purchase-parts').textContent);
            const initial = JSON.parse(document.getElementById('purchase-initial').textContent);
            const aliases = initial.aliases || {};
            const byId = new Map(parts.map((p) => [p.id, p]));
            // Cocokkan dari AWAL kata ("ip" tidak cocok dengan "flip", "11" tidak cocok dengan "f711").
            const tokenize = (p) => { p.tokens = p.search.split(/[^a-z0-9]+/).filter(Boolean); };
            parts.forEach(tokenize);
            const csrf = document.querySelector('#purchase-form input[name=_token]').value;
            function variantTag(variant) {
                const tag = document.createElement('span');
                tag.className = variant ? 'variant-tag' : 'muted';
                tag.textContent = variant || '—';
                return tag;
            }
            const form = document.getElementById('purchase-form');
            const list = document.getElementById('purchase-rows');
            const template = document.getElementById('purchase-row');
            const search = document.getElementById('part-search');
            const results = document.getElementById('part-results');
            const note = document.getElementById('part-results-note');
            const digits = (value) => parseInt(String(value ?? '').replace(/\D+/g, ''), 10) || 0;
            const rupiah = (value) => 'Rp ' + value.toLocaleString('id-ID');
            const formatCost = (value) => (value === '' || value === null || value === undefined) ? '' : digits(value).toLocaleString('id-ID');
            const LIMIT = 80;
            const filter = { category: '', brand: '' };
            let active = -1;

            function renumber() {
                list.querySelectorAll('[data-row]').forEach((row, i) => {
                    row.querySelectorAll('[data-field]').forEach((field) => { field.name = `items[${i}][${field.dataset.field}]`; });
                });
            }

            function inList(id) { return list.querySelector(`[data-row][data-part="${id}"]`); }

            function recalc() {
                let total = 0, qty = 0, count = 0;
                list.querySelectorAll('[data-row]').forEach((row) => {
                    const q = digits(row.querySelector('[data-field=quantity]').value);
                    const c = digits(row.querySelector('[data-field=unit_cost]').value);
                    row.querySelector('[data-subtotal]').textContent = rupiah(q * c);
                    total += q * c; qty += q; count++;
                });
                document.getElementById('purchase-total').textContent = rupiah(total);
                document.getElementById('purchase-qty').textContent = qty;
                document.getElementById('purchase-count').textContent = count;
                document.getElementById('purchase-empty').hidden = count > 0;
                document.querySelector('.stockin-head-row').hidden = count === 0;
            }

            function addPart(id, quantity, cost) {
                const part = byId.get(Number(id));
                if (!part) return;
                const existing = inList(part.id);
                if (existing) {
                    const input = existing.querySelector('[data-field=quantity]');
                    input.value = digits(input.value) + (quantity || 1);
                    existing.classList.remove('is-flash'); void existing.offsetWidth; existing.classList.add('is-flash');
                    recalc(); markAdded();
                    return;
                }
                if (list.querySelectorAll('[data-row]').length >= initial.max) return;
                const row = template.content.firstElementChild.cloneNode(true);
                row.dataset.part = part.id;
                row.querySelector('[data-field=spare_part_id]').value = part.id;
                row.querySelector('[data-name]').textContent = part.base;
                row.querySelector('[data-variant]').append(variantTag(part.variant));
                row.querySelector('[data-stock]').textContent = 'Stok sekarang ' + part.stock;
                row.querySelector('[data-field=quantity]').value = quantity || 1;
                row.querySelector('[data-field=unit_cost]').value = formatCost(cost ?? part.cost);
                list.appendChild(row);
                row.classList.add('is-flash');
                renumber(); recalc(); markAdded();
                if (window.lucide) window.lucide.createIcons();
            }

            // Kata cocok bila ada kata di nama/SKU/tipe HP yang diawali kata itu, atau sebutan
            // sehari-harinya (iphone → ip, batre → batt, samsung → sm).
            function matches(part, word) {
                const options = [word, ...(aliases[word] || [])];
                const plain = word.replace(/[^a-z0-9]+/g, '');
                return part.tokens.some((token) => options.some((o) => token.startsWith(o)) || (plain && token.startsWith(plain)));
            }

            function render() {
                const words = search.value.toLowerCase().split(/\s+/).filter(Boolean);
                const hits = parts.filter((p) =>
                    (!filter.category || String(p.category) === filter.category)
                    && (!filter.brand || p.brands.includes(filter.brand))
                    && words.every((w) => matches(p, w)));
                results.innerHTML = '';
                active = -1;
                hits.slice(0, LIMIT).forEach((p) => {
                    const li = document.createElement('li');
                    li.setAttribute('role', 'option');
                    li.dataset.id = p.id;
                    const text = document.createElement('div');
                    const name = document.createElement('span'); name.className = 'pick-name'; name.textContent = p.base;
                    const meta = document.createElement('small');
                    meta.textContent = 'Stok ' + p.stock + (p.cost ? ' · modal ' + rupiah(p.cost) : ' · modal belum ada');
                    text.append(name, meta);
                    const quality = document.createElement('div'); quality.className = 'pick-quality';
                    quality.append(variantTag(p.variant));
                    const actions = document.createElement('div'); actions.className = 'pick-actions';
                    const other = document.createElement('button');
                    other.type = 'button'; other.className = 'pick-variant'; other.dataset.newVariant = '';
                    other.textContent = '+ Kualitas lain';
                    other.title = 'Barang sama, kualitas baru yang belum ada di katalog';
                    const badge = document.createElement('span'); badge.className = 'pick-add';
                    actions.append(other, badge);
                    li.append(text, quality, actions);
                    results.appendChild(li);
                });
                markAdded();
                const filtered = words.length || filter.category || filter.brand;
                note.textContent = !hits.length
                    ? 'Tidak ketemu. Coba kata lain, ganti kategori/merek, atau tambah dulu di Katalog.'
                    : hits.length > LIMIT ? `Menampilkan ${LIMIT} dari ${hits.length} barang — ketik lebih spesifik.`
                    : filtered ? hits.length + ' barang cocok.' : '';
            }

            function markAdded() {
                results.querySelectorAll('li[data-id]').forEach((li) => {
                    const row = inList(li.dataset.id);
                    const badge = li.querySelector('.pick-add');
                    li.classList.toggle('is-added', !!row);
                    badge.textContent = row ? '✓ ' + digits(row.querySelector('[data-field=quantity]').value) + ' pcs · +1' : '+ Tambah';
                });
            }

            function pick(li) {
                if (!li || !li.dataset.id) return;
                addPart(li.dataset.id);
            }

            // Kualitas baru (CR-UJI-12): buat sparepart baru dari barang ini (kategori + tipe HP disalin),
            // lalu langsung masuk daftar Barang Masuk.
            function openVariantForm(li) {
                results.querySelectorAll('.pick-variant-form').forEach((f) => f.remove());
                const source = byId.get(Number(li.dataset.id));
                const box = document.createElement('li'); // di dalam <ul>, tanpa data-id (bukan pilihan)
                box.className = 'pick-variant-form';
                box.innerHTML = '<p>Kualitas baru untuk <strong></strong></p>'
                    + '<div class="pick-variant-fields">'
                    + '<label><span>Nama kualitas</span><input type="text" maxlength="80" data-v-name placeholder="mis. OLED ZY" autocomplete="off"></label>'
                    + '<label><span>Modal / pcs</span><span class="rp-input"><span>Rp</span><input type="text" inputmode="numeric" maxlength="15" data-v-cost placeholder="0" autocomplete="off"></span></label>'
                    + '<button type="button" class="customer-btn primary small" data-v-save>Buat &amp; tambah</button>'
                    + '<button type="button" class="customer-btn ghost small" data-v-cancel>Batal</button>'
                    + '</div><p class="field-error" data-v-error hidden></p>';
                box.querySelector('strong').textContent = source.base;
                li.after(box);
                box.querySelector('[data-v-name]').focus();
            }

            async function saveVariant(box) {
                const li = box.previousElementSibling;
                const name = box.querySelector('[data-v-name]').value.trim();
                const error = box.querySelector('[data-v-error]');
                if (!name) { error.textContent = 'Tulis nama kualitas barunya.'; error.hidden = false; return; }
                const button = box.querySelector('[data-v-save]');
                button.disabled = true;
                const body = new FormData();
                body.append('_token', csrf);
                body.append('variant', name);
                body.append('cost_price', box.querySelector('[data-v-cost]').value);
                try {
                    const res = await fetch(initial.variantUrl.replace('/sparepart/0/', '/sparepart/' + li.dataset.id + '/'), {
                        method: 'POST', body, credentials: 'same-origin', headers: { Accept: 'application/json' },
                    });
                    const data = await res.json().catch(() => ({}));
                    if (!res.ok) {
                        error.textContent = Object.values(data.errors || {})[0]?.[0] || 'Gagal membuat kualitas baru. Muat ulang halaman lalu coba lagi.';
                        error.hidden = false;
                        button.disabled = false;
                        return;
                    }
                    tokenize(data);
                    parts.push(data);
                    byId.set(data.id, data);
                    box.remove();
                    addPart(data.id, 1, data.cost);
                    render();
                } catch (_) {
                    error.textContent = 'Koneksi gagal. Coba lagi.';
                    error.hidden = false;
                    button.disabled = false;
                }
            }

            results.addEventListener('keydown', (e) => {
                const box = e.target.closest('.pick-variant-form');
                if (!box) return;
                if (e.key === 'Enter') { e.preventDefault(); saveVariant(box); } // jangan kirim form utama
                if (e.key === 'Escape') box.remove();
            });
            results.addEventListener('input', (e) => {
                if (e.target.matches('[data-v-cost]')) e.target.value = formatCost(e.target.value);
            });

            document.querySelectorAll('[data-filter-group]').forEach((group) => {
                group.addEventListener('click', (e) => {
                    const chip = e.target.closest('[data-filter]');
                    if (!chip) return;
                    group.querySelectorAll('[data-filter]').forEach((c) => c.classList.toggle('is-active', c === chip));
                    filter[group.dataset.filterGroup] = chip.dataset.filter;
                    render();
                });
            });

            let typing = null;
            search.addEventListener('input', () => { clearTimeout(typing); typing = setTimeout(render, 120); });
            search.addEventListener('keydown', (e) => {
                const items = [...results.querySelectorAll('li[data-id]')];
                if (e.key === 'ArrowDown' || e.key === 'ArrowUp') {
                    e.preventDefault();
                    if (!items.length) return;
                    active = (active + (e.key === 'ArrowDown' ? 1 : -1) + items.length) % items.length;
                    items.forEach((li, i) => li.classList.toggle('is-active', i === active));
                    items[active].scrollIntoView({ block: 'nearest' });
                } else if (e.key === 'Enter') {
                    e.preventDefault(); // jangan kirim form
                    pick(items[active] || (items.length === 1 ? items[0] : null));
                } else if (e.key === 'Escape') {
                    search.value = ''; render();
                }
            });
            results.addEventListener('click', (e) => {
                const box = e.target.closest('.pick-variant-form');
                if (box) {
                    if (e.target.closest('[data-v-save]')) saveVariant(box);
                    if (e.target.closest('[data-v-cancel]')) box.remove();
                    return;
                }
                if (e.target.closest('[data-new-variant]')) { openVariantForm(e.target.closest('li')); return; }
                pick(e.target.closest('li'));
            });

            list.addEventListener('click', (e) => {
                const step = e.target.closest('[data-step]');
                if (step) {
                    const input = step.parentElement.querySelector('input');
                    input.value = Math.max(1, digits(input.value) + Number(step.dataset.step));
                    recalc(); markAdded();
                    return;
                }
                const remove = e.target.closest('[data-remove]');
                if (remove) { remove.closest('[data-row]').remove(); renumber(); recalc(); markAdded(); }
            });
            list.addEventListener('input', (e) => {
                if (e.target.dataset.field === 'unit_cost') e.target.value = formatCost(e.target.value);
                recalc(); markAdded();
            });

            (initial.items || []).forEach((item) => addPart(item.spare_part_id, digits(item.quantity) || 1, item.unit_cost ?? null));
            if (initial.preselect) addPart(initial.preselect);
            render();
            recalc();

            form.addEventListener('submit', (e) => {
                if (!list.querySelector('[data-row]')) {
                    e.preventDefault();
                    search.focus();
                    document.getElementById('purchase-empty').classList.add('is-warning');
                    return;
                }
                // Cegah klik ganda di sisi browser; server tetap idempoten lewat submission_token.
                form.querySelector('[data-submit]').disabled = true;
            });
        })();
    </script>

    </div>{{-- /page-narrow --}}

@endsection
