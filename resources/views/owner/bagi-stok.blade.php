{{-- Owner: stok masuk dibagi ke toko (CR-UJI-32). Langkah 1 catat barang datang, langkah 2 bagi dengan + / −. --}}
@extends('owner.layout')

@section('title', 'Stok Masuk & Bagi')
@section('heading', 'Stok Sparepart')

@section('content')

    @include('owner._tabs', ['group' => 'stok'])

    <div class="split-page">

    <header class="owner-head split-head">
        <div>
            <h2>Stok Masuk &amp; Bagi ke Toko</h2>
            <p>Catat barang yang datang, lalu bagi ke toko. Stok baru masuk ke toko setelah semua barang habis dibagi dan disimpan.</p>
        </div>
        <ol class="split-steps" aria-label="Langkah">
            <li data-step-label="1" class="is-current"><span>1</span> Catat barang datang</li>
            <li data-step-label="2"><span>2</span> Bagi ke toko</li>
        </ol>
    </header>

    <div class="split-toast" id="split-toast" role="alert" hidden></div>

    @if ($errors->any())
        <div class="customer-alert" role="alert">{{ $errors->first() }}</div>
    @endif

    <form method="POST" action="{{ route('owner.bagi-stok.store') }}" id="split-form" class="stockin" novalidate>
        @csrf
        <input type="hidden" name="submission_token" value="{{ old('submission_token', $token) }}">

        <div data-pane="1">
            <section class="customers-card customer-form-card split-nota">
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
                    </div>
                    <div class="form-field">
                        <label for="supplier_invoice">No. nota supplier</label>
                        <input type="text" id="supplier_invoice" name="supplier_invoice" maxlength="100" value="{{ old('supplier_invoice') }}" placeholder="Boleh kosong">
                    </div>
                    <div class="form-field">
                        <label for="purchased_on">Tanggal beli <span aria-hidden="true">*</span></label>
                        <input type="date" id="purchased_on" name="purchased_on" required max="{{ $today }}" value="{{ old('purchased_on', $today) }}">
                    </div>
                </div>
            </section>

            <div class="split-grid">
            <section class="customers-card customer-form-card split-pick">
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

            <aside class="customers-card customer-form-card split-cart">
                <p class="field-label">BARANG DATANG</p>
                <div class="stockin-list" id="purchase-rows" aria-live="polite"></div>
                <p class="stockin-empty" id="purchase-empty">Belum ada barang.<br>Klik barang di sebelah kiri untuk menambahkan.</p>
                <div class="split-cart-foot">
                    <div class="stockin-total">
                        <span><strong id="purchase-count">0</strong> barang · <strong id="purchase-qty">0</strong> pcs</span>
                        <span>Total <strong id="purchase-total">Rp 0</strong></span>
                    </div>
                    <button type="button" class="customer-btn primary split-next" data-go="2">Lanjut: bagi ke toko <i data-lucide="arrow-right" aria-hidden="true"></i></button>
                </div>
            </aside>
            </div>
        </div>

        <div data-pane="2" hidden>
            <section class="customers-card customer-form-card">
                <p class="field-label">BAGI KE TOKO</p>
                <p class="split-hint">Klik <b>+</b> di kolom toko tujuan. Kolom <b>Sisa</b> harus jadi <b>0</b> di semua baris sebelum bisa disimpan.</p>
                <div class="split-table-wrap">
                    <table class="split-table">
                        <thead>
                            <tr>
                                <th scope="col">Barang</th>
                                <th scope="col" class="num">Datang</th>
                                @foreach ($branches as $branch)
                                    <th scope="col" class="split-col-store"><span class="split-code">{{ $branch['code'] }}</span> {{ $branch['name'] }}</th>
                                @endforeach
                                <th scope="col" class="num">Sisa</th>
                            </tr>
                        </thead>
                        <tbody id="split-list"></tbody>
                        <tfoot>
                            <tr>
                                <th scope="row">Total</th>
                                <td class="num" data-total-qty>0</td>
                                @foreach ($branches as $branch)
                                    <td class="split-col-store" data-total-branch="{{ $branch['id'] }}">0</td>
                                @endforeach
                                <td class="num" data-total-left>0</td>
                            </tr>
                        </tfoot>
                    </table>
                </div>

                <div class="split-foot">
                    <div class="form-field split-note">
                        <label for="note">Catatan</label>
                        <textarea id="note" name="note" maxlength="500" rows="2" placeholder="Opsional">{{ old('note') }}</textarea>
                    </div>
                    <div class="split-actions">
                        <button type="button" class="customer-btn ghost" data-go="1"><i data-lucide="arrow-left" aria-hidden="true"></i> Kembali</button>
                        <button type="submit" class="customer-btn primary" data-submit>Simpan &amp; masukkan ke toko</button>
                    </div>
                </div>
            </section>
        </div>
    </form>

    <template id="purchase-row">
        <div class="stockin-row" data-row>
            <input type="hidden" data-field="spare_part_id">
            @foreach ($branches as $branch)
                <input type="hidden" data-field="split" data-branch="{{ $branch['id'] }}" value="0">
            @endforeach
            <div class="stockin-name">
                <strong data-name></strong>
                <span class="split-meta"><span data-variant></span><span class="cell-sub" data-stock></span></span>
            </div>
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
    @php($initial = ['items' => array_values((array) old('items', [])), 'max' => $maxItems, 'aliases' => $aliases, 'branches' => $branches, 'step' => $errors->any() ? 2 : 1])
    <script type="application/json" @nonce id="purchase-initial">@json($initial)</script>

    <script @nonce>
        (() => {
            const parts = JSON.parse(document.getElementById('purchase-parts').textContent);
            const initial = JSON.parse(document.getElementById('purchase-initial').textContent);
            const aliases = initial.aliases || {};
            const branches = initial.branches || [];
            const byId = new Map(parts.map((p) => [p.id, p]));
            parts.forEach((p) => { p.tokens = p.search.split(/[^a-z0-9]+/).filter(Boolean); });
            const form = document.getElementById('split-form');
            const list = document.getElementById('purchase-rows');
            const template = document.getElementById('purchase-row');
            const search = document.getElementById('part-search');
            const results = document.getElementById('part-results');
            const note = document.getElementById('part-results-note');
            const splitList = document.getElementById('split-list');
            const toast = document.getElementById('split-toast');
            const digits = (value) => parseInt(String(value ?? '').replace(/\D+/g, ''), 10) || 0;
            const rupiah = (value) => 'Rp ' + value.toLocaleString('id-ID');
            const formatCost = (value) => (value === '' || value === null || value === undefined) ? '' : digits(value).toLocaleString('id-ID');
            const totalStock = (part) => Object.values(part.stock || {}).reduce((a, b) => a + b, 0);
            const LIMIT = 80;
            const filter = { category: '', brand: '' };
            let active = -1;

            function variantTag(variant) {
                const tag = document.createElement('span');
                tag.className = variant ? 'variant-tag' : 'muted';
                tag.textContent = variant || '—';
                return tag;
            }

            function renumber() {
                list.querySelectorAll('[data-row]').forEach((row, i) => {
                    row.querySelectorAll('[data-field]').forEach((field) => {
                        field.name = field.dataset.field === 'split'
                            ? `items[${i}][split][${field.dataset.branch}]`
                            : `items[${i}][${field.dataset.field}]`;
                    });
                });
            }

            const rows = () => [...list.querySelectorAll('[data-row]')];
            const inList = (id) => list.querySelector(`[data-row][data-part="${id}"]`);
            const quantity = (row) => digits(row.querySelector('[data-field=quantity]').value);
            const splitInput = (row, branchId) => row.querySelector(`[data-field=split][data-branch="${branchId}"]`);
            const shared = (row) => branches.reduce((sum, b) => sum + digits(splitInput(row, b.id).value), 0);
            const left = (row) => quantity(row) - shared(row);

            function recalc() {
                let total = 0, qty = 0, count = 0;
                rows().forEach((row) => {
                    const q = quantity(row);
                    const c = digits(row.querySelector('[data-field=unit_cost]').value);
                    row.querySelector('[data-subtotal]').textContent = rupiah(q * c);
                    total += q * c; qty += q; count++;
                });
                document.getElementById('purchase-total').textContent = rupiah(total);
                document.getElementById('purchase-qty').textContent = qty;
                document.getElementById('purchase-count').textContent = count;
                document.getElementById('purchase-empty').hidden = count > 0;
            }

            function addPart(id, qty, cost, split) {
                const part = byId.get(Number(id));
                if (!part) return;
                const existing = inList(part.id);
                if (existing) {
                    const input = existing.querySelector('[data-field=quantity]');
                    input.value = quantity(existing) + (qty || 1);
                    existing.classList.remove('is-flash'); void existing.offsetWidth; existing.classList.add('is-flash');
                    recalc(); markAdded();
                    return;
                }
                if (rows().length >= initial.max) return;
                const row = template.content.firstElementChild.cloneNode(true);
                row.dataset.part = part.id;
                row.querySelector('[data-field=spare_part_id]').value = part.id;
                row.querySelector('[data-name]').textContent = part.base;
                row.querySelector('[data-variant]').append(variantTag(part.variant));
                row.querySelector('[data-stock]').textContent = 'Stok semua toko ' + totalStock(part);
                row.querySelector('[data-field=quantity]').value = qty || 1;
                row.querySelector('[data-field=unit_cost]').value = formatCost(cost ?? part.cost);
                Object.entries(split || {}).forEach(([branchId, n]) => {
                    const input = splitInput(row, branchId);
                    if (input) input.value = digits(n);
                });
                list.appendChild(row);
                row.classList.add('is-flash');
                renumber(); recalc(); markAdded();
                if (window.lucide) window.lucide.createIcons();
            }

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
                    meta.textContent = 'Stok semua toko ' + totalStock(p) + (p.cost ? ' · modal ' + rupiah(p.cost) : ' · modal belum ada');
                    text.append(name, meta);
                    const quality = document.createElement('div'); quality.className = 'pick-quality';
                    quality.append(variantTag(p.variant));
                    const actions = document.createElement('div'); actions.className = 'pick-actions';
                    const badge = document.createElement('span'); badge.className = 'pick-add';
                    actions.append(badge);
                    li.append(text, quality, actions);
                    results.appendChild(li);
                });
                markAdded();
                const filtered = words.length || filter.category || filter.brand;
                note.textContent = !hits.length
                    ? 'Tidak ketemu. Coba kata lain, ganti kategori/merek, atau tambah dulu di Katalog toko.'
                    : hits.length > LIMIT ? `Menampilkan ${LIMIT} dari ${hits.length} barang — ketik lebih spesifik.`
                    : filtered ? hits.length + ' barang cocok.' : '';
            }

            function markAdded() {
                results.querySelectorAll('li[data-id]').forEach((li) => {
                    const row = inList(li.dataset.id);
                    li.classList.toggle('is-added', !!row);
                    li.querySelector('.pick-add').textContent = row ? '✓ ' + quantity(row) + ' pcs · +1' : '+ Tambah';
                });
            }

            // ---- Langkah 2: bagi ke toko ----
            function renderSplit() {
                splitList.innerHTML = '';
                rows().forEach((row) => {
                    if (shared(row) > quantity(row)) {
                        branches.forEach((b) => { splitInput(row, b.id).value = 0; }); // jumlah datang dikurangi: bagi ulang
                    }
                    const part = byId.get(Number(row.dataset.part));
                    const item = document.createElement('tr');
                    item.className = 'split-item';
                    item.dataset.splitPart = row.dataset.part;
                    const head = document.createElement('th'); head.scope = 'row';
                    const name = document.createElement('strong'); name.textContent = part.base;
                    head.append(name, variantTag(part.variant));
                    const came = document.createElement('td'); came.className = 'num split-came'; came.textContent = quantity(row);
                    item.append(head, came);
                    branches.forEach((b) => {
                        const store = document.createElement('td'); store.className = 'split-store split-col-store';
                        store.innerHTML = '<div class="stockin-qty" role="group">'
                            + '<button type="button" class="qty-btn" data-move="-1">−</button>'
                            + '<output data-count></output>'
                            + '<button type="button" class="qty-btn" data-move="1">+</button></div>'
                            + '<small class="cell-sub"></small>';
                        store.dataset.branch = b.id;
                        store.querySelector('[role=group]').setAttribute('aria-label', 'Jumlah untuk ' + b.name);
                        store.querySelector('[data-move="-1"]').setAttribute('aria-label', 'Kurangi ' + b.name);
                        store.querySelector('[data-move="1"]').setAttribute('aria-label', 'Tambah ke ' + b.name);
                        store.querySelector('small').textContent = 'stok sekarang ' + ((part.stock || {})[b.id] || 0);
                        item.append(store);
                    });
                    const rest = document.createElement('td'); rest.className = 'num';
                    const badge = document.createElement('span'); badge.className = 'split-left'; badge.dataset.left = '';
                    badge.title = 'Belum dibagi';
                    rest.append(badge);
                    item.append(rest);
                    splitList.append(item);
                    refreshItem(item);
                });
                refreshTotals();
            }

            function refreshItem(item) {
                const row = inList(item.dataset.splitPart);
                const rest = left(row);
                const badge = item.querySelector('[data-left]');
                badge.textContent = rest === 0 ? '0 ✓' : rest;
                badge.classList.toggle('is-done', rest === 0);
                item.classList.toggle('is-done', rest === 0);
                if (rest === 0) item.classList.remove('is-missing');
                item.querySelectorAll('.split-store').forEach((store) => {
                    const n = digits(splitInput(row, store.dataset.branch).value);
                    store.querySelector('[data-count]').textContent = n;
                    store.querySelector('[data-move="-1"]').disabled = n === 0;
                    store.querySelector('[data-move="1"]').disabled = rest === 0;
                    store.classList.toggle('has-qty', n > 0);
                });
            }

            function refreshTotals() {
                const all = rows();
                document.querySelector('[data-total-qty]').textContent = all.reduce((s, r) => s + quantity(r), 0);
                branches.forEach((b) => {
                    document.querySelector(`[data-total-branch="${b.id}"]`).textContent =
                        all.reduce((s, r) => s + digits(splitInput(r, b.id).value), 0);
                });
                const rest = all.reduce((s, r) => s + left(r), 0);
                const cell = document.querySelector('[data-total-left]');
                cell.textContent = rest === 0 ? '0 ✓' : rest;
                cell.classList.toggle('is-done', rest === 0);
            }

            splitList.addEventListener('click', (e) => {
                const button = e.target.closest('[data-move]');
                if (!button) return;
                const item = button.closest('.split-item');
                const row = inList(item.dataset.splitPart);
                const input = splitInput(row, button.closest('.split-store').dataset.branch);
                const step = Number(button.dataset.move);
                if (step > 0 && left(row) === 0) return;
                input.value = Math.max(0, digits(input.value) + step);
                refreshItem(item);
                refreshTotals();
                if (!splitList.querySelector('.split-item.is-missing')) toast.hidden = true;
            });

            function showToast(text) {
                toast.textContent = text;
                toast.hidden = false;
                clearTimeout(showToast.timer);
                showToast.timer = setTimeout(() => { toast.hidden = true; }, 6000);
            }

            function goTo(step) {
                if (step === 2) {
                    if (!rows().length) {
                        search.focus();
                        document.getElementById('purchase-empty').classList.add('is-warning');
                        return;
                    }
                    const noCost = rows().find((row) => row.querySelector('[data-field=unit_cost]').value.trim() === '');
                    if (noCost) {
                        showToast('Harga beli belum diisi: ' + byId.get(Number(noCost.dataset.part)).base);
                        noCost.querySelector('[data-field=unit_cost]').focus();
                        return;
                    }
                    renderSplit();
                }
                toast.hidden = true;
                form.querySelectorAll('[data-pane]').forEach((pane) => { pane.hidden = pane.dataset.pane !== String(step); });
                form.querySelectorAll('[data-step-label]').forEach((label) => label.classList.toggle('is-current', label.dataset.stepLabel === String(step)));
                window.scrollTo({ top: 0, behavior: 'smooth' });
            }
            form.addEventListener('click', (e) => {
                const go = e.target.closest('[data-go]');
                if (go) goTo(Number(go.dataset.go));
            });

            // ---- Langkah 1: pilih barang ----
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
                    e.preventDefault();
                    const li = items[active] || (items.length === 1 ? items[0] : null);
                    if (li) addPart(li.dataset.id);
                } else if (e.key === 'Escape') {
                    search.value = ''; render();
                }
            });
            results.addEventListener('click', (e) => {
                const li = e.target.closest('li[data-id]');
                if (li) addPart(li.dataset.id);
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
            form.addEventListener('keydown', (e) => {
                if (e.key === 'Enter' && e.target.tagName === 'INPUT') e.preventDefault(); // Enter tidak langsung menyimpan
            });

            form.addEventListener('submit', (e) => {
                const missing = rows().filter((row) => left(row) !== 0);
                if (missing.length) {
                    e.preventDefault();
                    splitList.querySelectorAll('.split-item').forEach((item) => {
                        item.classList.toggle('is-missing', left(inList(item.dataset.splitPart)) !== 0);
                    });
                    showToast('Belum bisa disimpan. Masih ada barang yang belum dibagi: '
                        + missing.map((row) => byId.get(Number(row.dataset.part)).base + ' (sisa ' + left(row) + ')').join(', ') + '.');
                    splitList.querySelector('.split-item.is-missing')?.scrollIntoView({ block: 'center', behavior: 'smooth' });
                    return;
                }
                form.querySelector('[data-submit]').disabled = true; // server tetap idempoten lewat submission_token
            });

            (initial.items || []).forEach((item) => addPart(item.spare_part_id, digits(item.quantity) || 1, item.unit_cost ?? null, item.split));
            render();
            recalc();
            if (initial.step === 2 && rows().length) goTo(2);
        })();
    </script>

    </div>{{-- /split-page --}}

@endsection
