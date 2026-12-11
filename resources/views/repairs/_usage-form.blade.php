{{-- Form Simpan Pemakaian (§14.4.4; AT-29): memilih belum mengurangi stok, simpan baru mengurangi.
     CR-UJI-17/19: satu kotak cari-pilih per baris (ketik → klik barang), hanya barang berstok + kebutuhan
     diagnosis (★ di atas), jumlah − / +. Param opsional: $usageTitle, $usageSubmit. --}}
@php
    $usageParts = $partOptions->map(fn ($part) => [
        'id' => $part->id,
        'name' => $part->name,
        'stock' => (int) ($part->branchBalance?->available ?? 0),
        'needed' => (bool) $part->is_needed,
        'search' => mb_strtolower($part->name.' '.$part->sku),
    ])->values();
@endphp
@isset($usageTitle)<p class="field-label usage-title">{{ $usageTitle }}</p>@endisset
<form method="POST" action="{{ $usageRoute }}" data-usage-form class="usage-form">
    @csrf
    <input type="hidden" name="batch_token" value="{{ $usageToken }}">
    @if ($partOptions->isEmpty())
        <p class="form-hint">Belum ada sparepart di stok toko ini. Minta Admin mencatat stok masuk dulu.</p>
    @else
        <div class="usage-rows" data-usage-rows>
            <div class="usage-row" data-usage-row>
                <div class="usage-combo">
                    <i data-lucide="search" aria-hidden="true"></i>
                    <input type="text" class="usage-input" data-usage-input placeholder="Ketik nama sparepart, mis. lcd a14" autocomplete="off" aria-label="Sparepart">
                    <input type="hidden" name="items[0][spare_part_id]" data-usage-id>
                    <ul class="usage-results" data-usage-results role="listbox" hidden></ul>
                </div>
                <div class="stockin-qty" role="group" aria-label="Jumlah">
                    <button type="button" class="qty-btn" data-step="-1" aria-label="Kurangi">−</button>
                    <input type="number" name="items[0][quantity]" min="1" max="1000" value="1" aria-label="Jumlah">
                    <button type="button" class="qty-btn" data-step="1" aria-label="Tambah">+</button>
                </div>
                <button type="button" class="stockin-remove" data-usage-remove aria-label="Hapus baris"><i data-lucide="x" aria-hidden="true"></i></button>
            </div>
        </div>
        <p class="usage-error" data-usage-error role="alert" hidden></p>
        <div class="usage-actions">
            <button type="button" class="customer-btn ghost small" data-usage-add><i data-lucide="plus"></i><span>Sparepart lain</span></button>
            <button type="submit" class="customer-btn primary" data-usage-submit
                    data-confirm="Simpan sparepart yang dipakai? Stok toko langsung berkurang.">{{ $usageSubmit ?? 'Simpan sparepart' }}</button>
        </div>
    @endif
</form>
@if ($partOptions->isNotEmpty())
<script type="application/json" @nonce data-usage-parts>@json($usageParts)</script>
<script @nonce>
    (() => {
        const form = document.querySelector('[data-usage-form]');
        const parts = JSON.parse(document.querySelector('[data-usage-parts]').textContent);
        const body = form.querySelector('[data-usage-rows]');
        const error = form.querySelector('[data-usage-error]');
        const max = {{ $maxUsageItems }};
        const esc = (s) => s.replace(/[&<>"]/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;' }[c]));

        const renumber = () => body.querySelectorAll('[data-usage-row]').forEach((row, i) => {
            row.querySelectorAll('[name^="items["]').forEach((f) => { f.name = f.name.replace(/items\[\d+\]/, `items[${i}]`); });
            row.querySelector('[data-usage-remove]').hidden = body.children.length === 1;
        });
        // Semua kata harus cocok di awal kata; kebutuhan diagnosis (★) di atas, stok habis di bawah.
        const matches = (q) => {
            const words = q.toLowerCase().trim().split(/\s+/).filter(Boolean);
            return parts.filter((p) => words.every((w) => p.search.split(/[^a-z0-9+]+/).some((t) => t.startsWith(w))))
                .sort((a, b) => (b.needed - a.needed) || ((b.stock > 0) - (a.stock > 0)))
                .slice(0, 8);
        };
        const show = (row) => {
            const list = row.querySelector('[data-usage-results]');
            const found = matches(row.querySelector('[data-usage-input]').value);
            list.innerHTML = found.length ? found.map((p, i) => `<li role="option" data-id="${p.id}" class="${i === 0 ? 'is-active' : ''} ${p.stock < 1 ? 'is-empty' : ''}">
                <span>${p.needed ? '<b class="usage-star" title="Kebutuhan diagnosis">★</b> ' : ''}${esc(p.name)}</span>
                <small>${p.stock < 1 ? 'stok habis' : 'stok ' + p.stock}</small></li>`).join('')
                : '<li class="usage-none">Tidak ketemu. Coba kata lain, mis. "lcd a14".</li>';
            list.hidden = false;
        };
        const pick = (row, id) => {
            const p = parts.find((x) => x.id === Number(id));
            if (!p || p.stock < 1) return;
            row.querySelector('[data-usage-id]').value = p.id;
            row.querySelector('[data-usage-input]').value = p.name;
            row.querySelector('[data-usage-input]').classList.add('is-picked');
            row.querySelector('[data-usage-results]').hidden = true;
            error.hidden = true;
        };
        body.addEventListener('focusin', (e) => { if (e.target.matches('[data-usage-input]')) show(e.target.closest('[data-usage-row]')); });
        body.addEventListener('input', (e) => {
            if (!e.target.matches('[data-usage-input]')) return;
            const row = e.target.closest('[data-usage-row]');
            row.querySelector('[data-usage-id]').value = '';
            e.target.classList.remove('is-picked');
            show(row);
        });
        body.addEventListener('keydown', (e) => {
            if (!e.target.matches('[data-usage-input]')) return;
            const row = e.target.closest('[data-usage-row]');
            const items = [...row.querySelectorAll('[data-usage-results] li[data-id]')];
            let i = items.findIndex((li) => li.classList.contains('is-active'));
            if (e.key === 'ArrowDown' || e.key === 'ArrowUp') {
                e.preventDefault();
                items[i]?.classList.remove('is-active');
                i = (i + (e.key === 'ArrowDown' ? 1 : -1) + items.length) % items.length;
                items[i]?.classList.add('is-active');
            } else if (e.key === 'Enter') {
                e.preventDefault();
                if (items[i]) pick(row, items[i].dataset.id);
            } else if (e.key === 'Escape') {
                row.querySelector('[data-usage-results]').hidden = true;
            }
        });
        body.addEventListener('mousedown', (e) => {
            const li = e.target.closest('[data-usage-results] li[data-id]');
            if (li) { e.preventDefault(); pick(li.closest('[data-usage-row]'), li.dataset.id); }
        });
        document.addEventListener('click', (e) => {
            if (!e.target.closest('.usage-combo')) body.querySelectorAll('[data-usage-results]').forEach((l) => { l.hidden = true; });
        });
        body.addEventListener('click', (e) => {
            const step = e.target.closest('[data-step]');
            if (step) { const input = step.parentElement.querySelector('input'); input.value = Math.max(1, (parseInt(input.value, 10) || 0) + Number(step.dataset.step)); return; }
            const remove = e.target.closest('[data-usage-remove]');
            if (remove && body.children.length > 1) { remove.closest('[data-usage-row]').remove(); renumber(); }
        });
        form.querySelector('[data-usage-add]').addEventListener('click', () => {
            if (body.children.length >= max) return;
            const clone = body.lastElementChild.cloneNode(true);
            clone.querySelector('[data-usage-input]').value = '';
            clone.querySelector('[data-usage-input]').classList.remove('is-picked');
            clone.querySelector('[data-usage-id]').value = '';
            clone.querySelector('[data-usage-results]').hidden = true;
            clone.querySelector('input[type=number]').value = 1;
            body.appendChild(clone);
            renumber();
            clone.querySelector('[data-usage-input]').focus();
        });
        // Wajib pilih dari daftar; baris kosong tidak dikirim.
        form.addEventListener('submit', (e) => {
            const rows = [...body.querySelectorAll('[data-usage-row]')];
            const typedNotPicked = rows.some((r) => r.querySelector('[data-usage-input]').value.trim() && !r.querySelector('[data-usage-id]').value);
            if (typedNotPicked || rows.every((r) => !r.querySelector('[data-usage-id]').value)) {
                e.preventDefault();
                e.stopImmediatePropagation();
                error.textContent = typedNotPicked ? 'Klik nama sparepart dari daftar yang muncul.' : 'Pilih sparepart dulu.';
                error.hidden = false;
                return;
            }
            rows.forEach((r) => { if (!r.querySelector('[data-usage-id]').value) r.querySelectorAll('[name^="items["]').forEach((f) => f.removeAttribute('name')); });
            form.querySelector('[data-usage-submit]').disabled = true;
        }, true);
        renumber();
    })();
</script>
@endif
