@extends($ws->layout())

@section('title', 'Sparepart')
@section('heading', 'Sparepart')

@section('content')

    @include('admin.sparepart._tabs')

    <section class="page-head">
        <p>Katalog dan harga dipakai bersama semua toko. Stok dihitung per cabang; stok cabang lain hanya bisa dilihat. Ubah harga dengan tombol ✎ di ujung baris.</p>
        <a href="{{ $ws->route('sparepart.create') }}" class="customer-btn primary"><i data-lucide="plus"></i><span>Tambah Sparepart</span></a>
    </section>

    @php
        $showShop = $ws->showsShopPrice();
        $rp = fn (?int $v) => $v === null ? null : 'Rp '.number_format($v, 0, ',', '.');
        // Link tab: pertahankan filter lain, ganti satu parameter, kembali ke halaman 1.
        $tabUrl = fn (array $change) => $ws->route('sparepart', array_filter(array_merge(
            ['q' => $keyword ?: null, 'kategori' => $categoryId, 'merek' => $brand, 'menipis' => $onlyLow ? 1 : null, 'tanpa_harga' => $noPrice ? 1 : null], $change
        ), fn ($v) => $v !== null && $v !== ''));
        $filtered = $keyword !== '' || $categoryId || $deviceModelId || $onlyLow || $brand || $noPrice;
        $priceInput = fn (string $field, ?int $value, string $label, bool $edited) => [
            'field' => $field, 'label' => $label,
            'value' => $edited ? old($field) : ($value === null ? '' : number_format($value, 0, ',', '.')),
        ];
    @endphp

    {{--
        Katalog + harga (CR-UJI-9). Tab, cari, centang, halaman, dan simpan harga dimuat tanpa reload
        (script di bawah mengganti bagian data-catalog-*). Tanpa JS semuanya tetap link/form biasa.
    --}}
    <section class="customers-card catalog-card" data-catalog>
        <div class="catalog-filter" data-catalog-tabs>
            <span class="catalog-filter-label">Kategori</span>
            <nav class="catalog-chips" aria-label="Kategori sparepart">
                <a href="{{ $tabUrl(['kategori' => null, 'merek' => null]) }}" @class(['status-chip', 'is-active' => ! $categoryId]) data-category-chip="">Semua</a>
                @foreach ($categoryTabs as $tab)
                    <a href="{{ $tabUrl(['kategori' => $tab['id'], 'merek' => null]) }}" @class(['status-chip', 'is-active' => $categoryId === $tab['id']]) data-category-chip="{{ $tab['id'] }}">
                        {{ $tab['name'] }} <span class="chip-count">{{ $tab['count'] }}</span>
                    </a>
                @endforeach
            </nav>
            @if ($brandTabs !== [])
                <span class="catalog-filter-label">Merek HP</span>
                <nav class="catalog-chips" aria-label="Merek HP">
                    <a href="{{ $tabUrl(['merek' => null]) }}" @class(['status-chip', 'is-active' => ! $brand]) data-brand-chip="">Semua</a>
                    @foreach ($brandTabs as $tab)
                        <a href="{{ $tabUrl(['merek' => $tab['name']]) }}" @class(['status-chip', 'is-active' => $brand === $tab['name']]) data-brand-chip="{{ $tab['name'] }}">
                            {{ $tab['name'] }} <span class="chip-count">{{ $tab['count'] }}</span>
                        </a>
                    @endforeach
                </nav>
            @endif
        </div>

        <div class="table-toolbar">
            <form method="GET" action="{{ $ws->route('sparepart') }}" class="table-toolbar-form toolbar-grow" role="search" data-catalog-search>
                <span data-catalog-hidden hidden>
                    @if ($categoryId)<input type="hidden" name="kategori" value="{{ $categoryId }}">@endif
                    @if ($brand)<input type="hidden" name="merek" value="{{ $brand }}">@endif
                </span>
                <div class="toolbar-search">
                    <i data-lucide="search" aria-hidden="true"></i>
                    <input type="search" id="q" name="q" value="{{ $keyword }}" maxlength="100" @if (! $filtered) autofocus @endif placeholder="Ketik untuk cari: lcd a15, batt ip 11…" aria-label="Cari sparepart" autocomplete="off">
                </div>
                <label class="toolbar-check">
                    <input type="checkbox" name="menipis" value="1" @checked($onlyLow)> <span>Habis/menipis</span>
                </label>
                <label class="toolbar-check">
                    <input type="checkbox" name="tanpa_harga" value="1" @checked($noPrice) data-no-price-filter> <span>Belum ada harga</span>
                </label>
                <button type="submit" class="period-apply">Cari</button>
                <span data-catalog-reset>
                    @if ($filtered)<a href="{{ $ws->route('sparepart') }}" class="toolbar-reset">Reset</a>@endif
                </span>
            </form>
        </div>

        <div class="catalog-results" data-catalog-results>
            @if ($parts->isEmpty())
                <div class="customers-empty"><p>{{ $filtered ? 'Tidak ada sparepart yang cocok.' : 'Katalog masih kosong. Tambah sparepart pertama.' }}</p></div>
            @else
                <div class="history-table-wrap">
                    <table class="history-table catalog-table price-table">
                        <colgroup>
                            <col>
                            <col class="w-quality">
                            <col class="w-money">
                            <col class="w-install">
                            @if ($showShop)<col class="w-money">@endif
                            <col class="w-stock">
                            <col class="w-action">
                        </colgroup>
                        <thead>
                            <tr>
                                <th scope="col">Sparepart</th>
                                <th scope="col">Kualitas</th>
                                <th scope="col" class="num">Modal</th>
                                <th scope="col" class="num">Harga pasang</th>
                                @if ($showShop)<th scope="col" class="num">Harga toko</th>@endif
                                <th scope="col" class="num" title="Stok toko ini; di bawahnya stok cabang lain">Stok</th>
                                <th scope="col"><span class="sr-only">Ubah harga</span></th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($parts as $part)
                                @php($mine = $part->branchBalance?->available ?? 0)
                                @php($models = $part->deviceModels->map->label())
                                @php($editing = $errors->any() && (int) old('_part') === $part->id)
                                <tr data-part-row="{{ $part->id }}" id="part-{{ $part->id }}">
                                    <td class="col-part">
                                        <a class="cell-link" href="{{ $ws->route('sparepart.show', $part) }}" title="{{ $part->name }}">{!! str_replace('/', '/<wbr>', e($part->baseName())) !!}</a>
                                        @unless ($part->is_active) <span class="pill pill-neutral">Nonaktif</span> @endunless
                                        <span class="cell-sub">
                                            {{ $part->category->name }}@if ($models->isNotEmpty()) · <span @if ($models->count() > 3) title="{{ $models->join(', ') }}" @endif>{{ $models->take(3)->join(', ') }}@if ($models->count() > 3) +{{ $models->count() - 3 }}@endif</span>@endif
                                        </span>
                                    </td>
                                    <td>@if ($part->variant)<span class="variant-tag">{{ $part->variant }}</span>@else<span class="muted">—</span>@endif</td>
                                    <td class="num" data-price="cost">{!! $rp($part->cost_price) ?? '<span class="muted">—</span>' !!}</td>
                                    <td class="num" data-price="install">
                                        @if ($part->install_price !== null)
                                            <strong>{{ $rp($part->install_price) }}</strong>
                                            @if ($part->install_price_min !== null && $part->install_price_min < $part->install_price)
                                                <span class="cell-sub">nego min {{ $rp($part->install_price_min) }}</span>
                                            @endif
                                        @else
                                            <span class="pill pill-neutral" title="Harga belum diisi">Belum ada harga</span>
                                        @endif
                                    </td>
                                    @if ($showShop)<td class="num" data-price="shop">{!! $rp($part->shop_price) ?? '<span class="muted">—</span>' !!}</td>@endif
                                    <td class="num">
                                        <span class="stock-cell">
                                            @if ($mine === 0)<span class="pill pill-danger">Habis</span>
                                            @elseif ($mine <= $part->min_stock)<span class="pill pill-warning">Menipis</span>
                                            @endif
                                            <strong>{{ $mine }}</strong>
                                        </span>
                                        @php($others = $stockByBranch->get($part->id, collect())->where('branch_id', '!=', $branchId))
                                        @if ($others->isNotEmpty())
                                            <span class="cell-sub branch-stock">@foreach ($others as $row)<span title="{{ $row['name'] }}">{{ $row['short'] }} {{ $row['available'] }}</span>@endforeach</span>
                                        @endif
                                    </td>
                                    <td class="col-action">
                                        <a href="{{ $ws->route('sparepart.edit', $part) }}#harga" class="price-edit-btn" data-price-edit="{{ $part->id }}" aria-controls="price-edit-{{ $part->id }}" aria-expanded="{{ $editing ? 'true' : 'false' }}" title="Ubah harga"><i data-lucide="pencil" aria-hidden="true"></i><span class="sr-only">Ubah harga {{ $part->name }}</span></a>
                                    </td>
                                </tr>
                                <tr class="price-edit-row" id="price-edit-{{ $part->id }}" @unless ($editing) hidden @endunless>
                                    <td colspan="{{ $showShop ? 7 : 6 }}">
                                        <form method="POST" action="{{ $ws->route('sparepart.harga', $part) }}" class="price-edit-form" data-price-form>
                                            @csrf
                                            @method('PATCH')
                                            <input type="hidden" name="_part" value="{{ $part->id }}">
                                            @foreach (array_filter([
                                                $priceInput('install_price', $part->install_price, 'Harga pasang', $editing),
                                                $priceInput('install_price_min', $part->install_price_min, 'Nego min', $editing),
                                                $priceInput('cost_price', $part->cost_price, 'Modal', $editing),
                                                $showShop ? $priceInput('shop_price', $part->shop_price, 'Harga toko', $editing) : null,
                                            ]) as $input)
                                                <label class="price-edit-field">
                                                    <span>{{ $input['label'] }}</span>
                                                    <span class="rp-input"><span>Rp</span><input type="text" inputmode="numeric" name="{{ $input['field'] }}" maxlength="15" value="{{ $input['value'] }}" placeholder="0" autocomplete="off"></span>
                                                    @if ($editing && $errors->has($input['field']))<small class="field-error">{{ $errors->first($input['field']) }}</small>@endif
                                                </label>
                                            @endforeach
                                            <div class="price-edit-actions">
                                                <button type="submit" class="customer-btn primary small">Simpan</button>
                                                <button type="button" class="customer-btn ghost small" data-price-cancel>Batal</button>
                                            </div>
                                        </form>
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif

            <div class="customers-footer">
                <span>{{ $parts->total() }} sparepart</span>
                @if ($parts->hasPages())
                    <nav class="customer-pagination" aria-label="Navigasi halaman sparepart">
                        @unless ($parts->onFirstPage())<a href="{{ $parts->previousPageUrl() }}" class="customer-btn small" rel="prev">Sebelumnya</a>@endunless
                        <span class="page-info">Halaman {{ $parts->currentPage() }} dari {{ $parts->lastPage() }}</span>
                        @if ($parts->hasMorePages())<a href="{{ $parts->nextPageUrl() }}" class="customer-btn small" rel="next">Berikutnya</a>@endif
                    </nav>
                @endif
            </div>
        </div>
    </section>
    <div class="catalog-toast" data-catalog-toast role="status" aria-live="polite" hidden></div>

    <script @nonce>
        (function () {
            const root = document.querySelector('[data-catalog]');
            if (!root || !window.fetch || !window.DOMParser) return;
            const form = root.querySelector('[data-catalog-search]');
            const search = form.querySelector('#q');
            const toast = document.querySelector('[data-catalog-toast]');
            let controller = null, toastTimer = null, typing = null;

            function showToast(text, isError) {
                toast.textContent = text.trim();
                toast.classList.toggle('is-error', !!isError);
                toast.hidden = false;
                clearTimeout(toastTimer);
                toastTimer = setTimeout(() => { toast.hidden = true; }, 3000);
            }

            // Ganti bagian katalog dengan isi dari halaman baru; posisi scroll tetap.
            function swap(html) {
                const doc = new DOMParser().parseFromString(html, 'text/html');
                if (!doc.querySelector('[data-catalog]')) return false;
                ['[data-catalog-tabs]', '[data-catalog-hidden]', '[data-catalog-reset]', '[data-catalog-results]'].forEach(function (sel) {
                    const now = root.querySelector(sel), next = doc.querySelector(sel);
                    if (now && next) now.replaceWith(document.importNode(next, true));
                });
                ['menipis', 'tanpa_harga'].forEach(function (name) {
                    const next = doc.querySelector('[data-catalog-search] [name="' + name + '"]');
                    form.querySelector('[name="' + name + '"]').checked = !!(next && next.checked);
                });
                if (document.activeElement !== search) search.value = doc.querySelector('#q').value;
                const alert = doc.querySelector('.customer-alert');
                if (alert) showToast(alert.textContent, !alert.classList.contains('success'));
                if (window.lucide) window.lucide.createIcons();
                return true;
            }

            async function load(url, options) {
                const opts = Object.assign({ push: true, method: 'GET', body: null, toTable: false }, options);
                if (controller) controller.abort();
                controller = new AbortController();
                root.classList.add('is-loading');
                try {
                    const res = await fetch(url, { method: opts.method, body: opts.body, signal: controller.signal, headers: { Accept: 'text/html' }, credentials: 'same-origin' });
                    if (!res.ok || !swap(await res.text())) throw new Error('reload');
                    const finalUrl = res.url.split('#')[0];
                    history[opts.push ? 'pushState' : 'replaceState']({ catalog: true }, '', finalUrl);
                    if (opts.toTable) {
                        const top = root.querySelector('[data-catalog-results]').getBoundingClientRect().top;
                        if (top < 0) window.scrollBy({ top: top - 80, behavior: 'smooth' });
                    }
                    return true;
                } catch (e) {
                    if (e.name === 'AbortError') return false;
                    if (opts.method === 'GET') location.href = url; else showToast('Gagal menyimpan. Muat ulang halaman lalu coba lagi.', true);
                    return false;
                } finally {
                    root.classList.remove('is-loading');
                }
            }

            function searchUrl() {
                const url = new URL(form.action);
                new FormData(form).forEach(function (value, key) { if (value !== '') url.searchParams.set(key, value); });
                return url.toString();
            }

            root.addEventListener('click', function (e) {
                const link = e.target.closest('[data-catalog-tabs] a, [data-catalog-reset] a, .customer-pagination a');
                if (link && !e.ctrlKey && !e.metaKey && !e.shiftKey && e.button === 0) {
                    e.preventDefault();
                    if (link.closest('[data-catalog-reset]')) search.value = '';
                    load(link.href, { toTable: !!link.closest('.customer-pagination') });
                    return;
                }
                const btn = e.target.closest('[data-price-edit]');
                if (btn) {
                    e.preventDefault();
                    const row = document.getElementById(btn.getAttribute('aria-controls'));
                    const opening = row.hidden;
                    root.querySelectorAll('.price-edit-row:not([hidden])').forEach(closeRow);
                    if (opening) {
                        row.hidden = false;
                        btn.setAttribute('aria-expanded', 'true');
                        const first = row.querySelector('input[type=text]');
                        first.focus(); first.select();
                    }
                    return;
                }
                if (e.target.closest('[data-price-cancel]')) closeRow(e.target.closest('.price-edit-row'));
            });

            function closeRow(row) {
                row.hidden = true;
                const btn = root.querySelector('[aria-controls="' + row.id + '"]');
                if (btn) btn.setAttribute('aria-expanded', 'false');
            }

            root.addEventListener('keydown', function (e) {
                if (e.key === 'Escape' && e.target.closest('.price-edit-row')) closeRow(e.target.closest('.price-edit-row'));
            });

            root.addEventListener('input', function (e) {
                if (e.target === search) {
                    clearTimeout(typing);
                    typing = setTimeout(() => load(searchUrl(), { push: false }), 350);
                    return;
                }
                if (!e.target.closest('.rp-input')) return;
                const digits = e.target.value.replace(/[^0-9]/g, '').replace(/^0+(?=[0-9])/, '');
                e.target.value = digits === '' ? '' : Number(digits).toLocaleString('id-ID');
            });

            root.addEventListener('change', function (e) {
                if (e.target.type === 'checkbox' && e.target.form === form) load(searchUrl());
            });

            root.addEventListener('submit', function (e) {
                if (e.target === form) {
                    e.preventDefault();
                    clearTimeout(typing);
                    load(searchUrl());
                    return;
                }
                const priceForm = e.target.closest('[data-price-form]');
                if (!priceForm) return;
                e.preventDefault();
                const id = priceForm.querySelector('[name=_part]').value;
                load(priceForm.action, { method: 'POST', body: new FormData(priceForm), push: false }).then(function (ok) {
                    if (!ok) return;
                    const open = root.querySelector('.price-edit-row:not([hidden]) input[type=text]');
                    if (open) { open.focus(); return; } // ada error: form tetap terbuka
                    const row = root.querySelector('[data-part-row="' + id + '"]');
                    if (row) { row.classList.remove('is-flash'); void row.offsetWidth; row.classList.add('is-flash'); }
                });
            });

            window.addEventListener('popstate', function () { load(location.href, { push: false }); });

            // Halaman dibuka biasa (tanpa JS fetch): fokus form error / tandai baris yang baru disimpan.
            const open = root.querySelector('.price-edit-row:not([hidden]) input[type=text]');
            if (open) open.focus();
            const hit = location.hash && document.querySelector(location.hash + '[data-part-row]');
            if (hit) hit.classList.add('is-flash');
        })();
    </script>

@endsection
