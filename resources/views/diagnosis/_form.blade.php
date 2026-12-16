{{--
    Form diagnosis bersama Teknisi & Admin (Slice 3A; keputusan 2a–6a).
    Variabel: $prefix ('teknisi.diagnosis' | 'admin.diagnosis'), $photoRoute, $isAdmin, $showFlash,
    + data DiagnosisPage::build (order, diagnosis, current, versions, partOptions, otherBranchStock, photos).
--}}
@php
    use App\Modules\Diagnosis\Enums\DiagnosisStatus;
    use App\Modules\Orders\Enums\ServiceStatus;
    use App\Modules\Orders\Services\AdditionalPhotoService;

    $tz = config('orders.number_timezone');
    $fmt = fn ($date) => $date->copy()->setTimezone($tz)->locale('id')->translatedFormat('j M Y, H:i');
    $status = $diagnosis?->status ?? DiagnosisStatus::BelumDimulai;
    $inspecting = $order->service_status === ServiceStatus::DalamPemeriksaan;
    $editable = $inspecting && $status->isEditableDraft();
    $correcting = $inspecting && $isAdmin && $status === DiagnosisStatus::MenungguReview;
    $showForm = $editable || $correcting;
    $lock = $diagnosis?->lock_version ?? 0;

    $rows = old('parts', $current?->partNeeds->map(fn ($need) => [
        'spare_part_id' => $need->spare_part_id,
        'manual_name' => $need->manual_name,
        'quantity' => $need->quantity,
    ])->all() ?? []);
    $rows = array_values((array) $rows);
    $rows[] = ['spare_part_id' => null, 'manual_name' => null, 'quantity' => 1];

    $optionLabel = function ($part) use ($isAdmin, $otherBranchStock) {
        $mine = (int) ($part->branchBalance?->available ?? 0);
        $label = $part->name.' — '.($mine > 0 ? "stok {$mine}" : 'Habis')
            .($part->install_price !== null ? ' — Rp '.number_format($part->install_price, 0, ',', '.') : '');
        if ($isAdmin) {
            $others = collect($otherBranchStock->get($part->id, []))
                ->reject(fn ($row) => $row['branch_id'] === auth()->user()->branch_id || $row['available'] < 1)
                ->map(fn ($row) => $row['short'].' '.$row['available']);
            if ($others->isNotEmpty()) {
                $label .= ' · cabang lain: '.$others->join(', ');
            }
        }
        if (! $part->is_active) {
            $label .= ' (nonaktif)';
        }

        return $label;
    };

    // CR-UJI-21: satu kotak ketik-lalu-klik (bukan <select> 2.000+ baris). Data sparepart dikirim sekali
    // sebagai JSON; yang cocok dengan HP pesanan (ok) tampil paling atas.
    $compatible = array_flip($compatiblePartIds ?? []);
    $partData = $partOptions->map(fn ($part) => [
        'id' => $part->id,
        'name' => $part->name,
        'meta' => trim(mb_substr($optionLabel($part), mb_strlen($part->name)), ' —'),
        'price' => $part->install_price,
        'min' => $part->install_price_min,
        'search' => mb_strtolower($part->name.' '.$part->deviceModels->map->label()->join(' ')),
        'ok' => isset($compatible[$part->id]),
        'has' => (int) ($part->branchBalance?->available ?? 0) > 0,
    ])->values();
    $partNames = $partOptions->pluck('name', 'id');
    $deviceLabel = trim($order->device_brand.' '.$order->device_model);
    $combo = fn (string $i, ?int $selected) => '<div class="usage-combo part-combo">'
        .'<i data-lucide="search" aria-hidden="true"></i>'
        .'<input type="text" class="usage-input'.($selected ? ' is-picked' : '').'" data-part-input placeholder="Ketik, mis. lcd '.e(mb_strtolower($order->device_model)).'" autocomplete="off" aria-label="Sparepart dari katalog" value="'.e($selected ? ($partNames[$selected] ?? '') : '').'">'
        .'<input type="hidden" name="parts['.$i.'][spare_part_id]" data-part-id value="'.($selected ?: '').'">'
        .'<ul class="usage-results" data-part-results role="listbox" hidden></ul></div>';
@endphp

@if ($showFlash && session('status'))
    <div class="customer-alert success" role="status">{{ session('status') }}</div>
@endif
@if ($errors->any())
    <div class="customer-alert" role="alert">{{ $errors->first() }}</div>
@endif

<section class="customers-card customer-form-card">
    <p class="field-label">RINGKASAN</p>
    <dl class="customer-detail">
        <div><dt>Status diagnosis</dt><dd><strong class="pill pill-{{ $status->tone() }}" data-diagnosis-status>{{ $status->label() }}</strong></dd></div>
        <div><dt>Status pesanan</dt><dd>{{ $order->service_status->label() }}</dd></div>
        <div><dt>Perangkat</dt><dd>{{ $order->device_brand }} {{ $order->device_model }}</dd></div>
        <div class="wide"><dt>Keluhan</dt><dd>{{ $order->complaint }}</dd></div>
        @if ($diagnosis?->approved_at)
            <div><dt>Disetujui</dt><dd>{{ $fmt($diagnosis->approved_at) }} WIB · {{ $diagnosis->approver?->name }}</dd></div>
        @endif
    </dl>
    @if ($status === DiagnosisStatus::PerluRevisi && $diagnosis->revision_note)
        <div class="customer-alert" role="note" style="margin-top:12px"><strong>Catatan revisi Admin:</strong> {{ $diagnosis->revision_note }}</div>
    @endif
</section>

@if ($order->service_status === ServiceStatus::BaruDicatat)
    <section class="customers-card customer-form-card">
        <p class="customers-description">Pesanan masih antre. Tekan <strong>Mulai Diagnosis</strong> saat mulai memeriksa HP; status otomatis menjadi Dalam Pemeriksaan.</p>
        <form method="POST" action="{{ route($prefix.'.mulai', $order) }}">
            @csrf
            <button type="submit" class="customer-btn primary"><i data-lucide="play"></i><span>Mulai Diagnosis</span></button>
        </form>
        @error('status') <p class="field-error">{{ $message }}</p> @enderror
    </section>
@elseif (! $inspecting && $status !== DiagnosisStatus::Disetujui)
    <section class="customers-card customer-form-card">
        <p class="customers-description">Diagnosis hanya bisa dikerjakan saat pesanan berstatus <strong>Dalam Pemeriksaan</strong>.</p>
    </section>
@elseif ($status === DiagnosisStatus::BelumDimulai)
    <section class="customers-card customer-form-card">
        <p class="customers-description">Diagnosis belum dimulai.</p>
        <form method="POST" action="{{ route($prefix.'.mulai', $order) }}">
            @csrf
            <button type="submit" class="customer-btn primary"><i data-lucide="play"></i><span>Mulai Diagnosis</span></button>
        </form>
    </section>
@endif

@if ($showForm)
    <section class="customers-card customer-form-card">
        <p class="field-label">{{ $correcting ? 'KOREKSI ADMIN (disimpan sebagai versi baru)' : 'ISI DIAGNOSIS' }}</p>
        <form method="POST" action="{{ route($prefix.($correcting ? '.koreksi' : '.draft'), $order) }}" id="diagnosisForm"
              @if ($editable) data-autosave-url="{{ route($prefix.'.draft', $order) }}" @endif>
            @csrf
            <input type="hidden" name="lock_version" value="{{ $lock }}" data-lock-version>

            {{-- CR-UJI-21: pelanggan menunggu → keputusan langsung di paling atas (paling cepat). --}}
            @if ($editable && $order->service_mode === \App\Modules\Orders\Enums\ServiceMode::Ditunggu)
                {{-- Pelanggan menunggu di toko: sampaikan langsung, catat jawabannya, tanpa kirim ke Admin. --}}
                <div class="walkin-panel" data-walkin>
                    <p class="walkin-title"><span class="pill pill-warning">Ditunggu</span> Pelanggan menunggu di toko — langsung tanya, tidak perlu kirim ke Admin</p>
                    <ol class="walkin-steps">
                        <li>Isi <strong>temuan</strong> dan <strong>estimasi biaya</strong> di bawah.</li>
                        <li>Sampaikan ke pelanggan: <strong data-walk-total>biaya belum diisi</strong>.</li>
                        <li>Klik jawaban pelanggan.</li>
                    </ol>
                    <div class="walkin-actions">
                        <button type="submit" class="customer-btn primary" name="decision" value="setuju" formaction="{{ route($prefix.'.langsung', $order) }}"
                                data-confirm="Pelanggan setuju dengan estimasi biaya? Pesanan langsung masuk Dalam Perbaikan.">
                            <i data-lucide="check"></i><span>Pelanggan setuju, kerjakan</span>
                        </button>
                    </div>
                    <details class="walkin-reject">
                        <summary>Pelanggan menolak?</summary>
                        <label for="walkin_reason">Alasan menolak</label>
                        <textarea id="walkin_reason" name="reason" rows="2" maxlength="500" placeholder="Contoh: biaya terlalu mahal, mau pikir-pikir dulu">{{ old('reason') }}</textarea>
                        <button type="submit" class="customer-btn danger" name="decision" value="tolak" formaction="{{ route($prefix.'.langsung', $order) }}"
                                data-confirm="Catat pelanggan menolak? Pesanan dibatalkan dan HP dikembalikan lewat Admin.">
                            Pelanggan menolak, batalkan
                        </button>
                    </details>
                    @error('decision') <p class="field-error">{{ $message }}</p> @enderror
                    @error('reason') <p class="field-error">{{ $message }}</p> @enderror
                </div>
            @endif

            <div class="form-grid">
                <div class="form-field wide">
                    <label for="findings">Temuan kerusakan <span aria-hidden="true">*</span></label>
                    <textarea id="findings" name="findings" rows="4" maxlength="5000" placeholder="Contoh: LCD retak, baterai drop 60%">{{ old('findings', $current?->findings) }}</textarea>
                </div>
                <div class="form-field wide">
                    <label for="recommendation">Tindakan / rekomendasi <span aria-hidden="true">*</span></label>
                    <textarea id="recommendation" name="recommendation" rows="3" maxlength="5000" placeholder="Contoh: ganti LCD dan baterai">{{ old('recommendation', $current?->recommendation) }}</textarea>
                </div>
                <div class="form-field">
                    <label for="estimated_total">Estimasi biaya total (Rp) <span aria-hidden="true">*</span></label>
                    <input type="text" inputmode="numeric" id="estimated_total" name="estimated_total" maxlength="15"
                           value="{{ old('estimated_total', $current?->estimated_total) }}" placeholder="Contoh: 850000">
                    <p class="form-hint">Satu angka final, sudah termasuk jasa.</p>
                    <p class="form-hint price-suggest" data-price-suggest hidden></p>
                </div>
                <div class="form-field">
                    <label for="estimated_duration">Estimasi durasi <span aria-hidden="true">*</span></label>
                    <input type="text" id="estimated_duration" name="estimated_duration" maxlength="100"
                           value="{{ old('estimated_duration', $current?->estimated_duration) }}" placeholder="Contoh: 2 jam / 1 hari">
                </div>
            </div>

            <p class="field-label" style="margin-top:16px">KEBUTUHAN SPAREPART (opsional, stok tidak dipotong)</p>
            <table class="history-table part-rows" id="partRows">
                <thead><tr><th>Dari katalog (ketik lalu klik)</th><th>atau tulis manual (belum ada di katalog)</th><th>Jumlah</th></tr></thead>
                <tbody>
                    @foreach ($rows as $i => $row)
                        <tr>
                            <td>{!! $combo((string) $i, (int) ($row['spare_part_id'] ?? 0) ?: null) !!}</td>
                            <td><input type="text" name="parts[{{ $i }}][manual_name]" maxlength="150" value="{{ $row['manual_name'] ?? '' }}" aria-label="Nama manual baris {{ $i + 1 }}"></td>
                            <td><input type="number" name="parts[{{ $i }}][quantity]" min="1" max="99" value="{{ $row['quantity'] ?? 1 }}" style="width:70px" aria-label="Jumlah baris {{ $i + 1 }}"></td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
            <button type="button" class="customer-btn ghost small" id="addPartRow" style="margin-top:8px"><i data-lucide="plus"></i><span>Tambah baris</span></button>

            <div class="lookup-form" style="margin-top:16px;gap:8px;flex-wrap:wrap">
                @if ($correcting)
                    <button type="submit" class="customer-btn primary">Simpan Koreksi</button>
                @else
                    <button type="submit" class="customer-btn">Simpan Draft</button>
                    <button type="submit" @class(['customer-btn', 'primary' => $order->service_mode !== \App\Modules\Orders\Enums\ServiceMode::Ditunggu]) formaction="{{ route($prefix.'.kirim', $order) }}"
                            data-confirm="Kirim diagnosis ke Admin? Setelah dikirim, Teknisi tidak bisa mengubah sampai Admin meminta revisi.">
                        Kirim ke Admin
                    </button>
                    <small class="form-hint" data-autosave-state>Tersimpan otomatis tiap 30 detik bila ada perubahan.</small>
                @endif
            </div>

        </form>
    </section>
@elseif ($current)
    <section class="customers-card customer-form-card">
        <p class="field-label">ISI DIAGNOSIS @if ($status === DiagnosisStatus::MenungguReview)(menunggu review Admin)@endif</p>
        @include('diagnosis._content', ['version' => $current])
    </section>
@endif

@if ($isAdmin && $inspecting && $status === DiagnosisStatus::MenungguReview)
    <section class="customers-card customer-form-card">
        <p class="field-label">REVIEW ADMIN</p>
        <form method="POST" action="{{ route($prefix.'.setujui', $order) }}" style="display:inline">
            @csrf
            <input type="hidden" name="lock_version" value="{{ $lock }}">
            <button type="submit" class="customer-btn primary"><i data-lucide="check"></i><span>Setujui Diagnosis</span></button>
        </form>
        <form method="POST" action="{{ route($prefix.'.revisi', $order) }}" class="lookup-form" style="margin-top:12px">
            @csrf
            <input type="hidden" name="lock_version" value="{{ $lock }}">
            <div class="form-field" style="flex:1">
                <label for="revision_note">Catatan revisi untuk Teknisi</label>
                <input type="text" id="revision_note" name="note" maxlength="1000" required placeholder="Contoh: cek ulang konektor cas">
            </div>
            <button type="submit" class="customer-btn">Minta Revisi</button>
        </form>
    </section>
@elseif ($isAdmin && $inspecting && $status === DiagnosisStatus::Disetujui)
    <section class="customers-card customer-form-card">
        <p class="field-label">BUKA LAGI DIAGNOSIS</p>
        <form method="POST" action="{{ route($prefix.'.revisi', $order) }}" class="lookup-form">
            @csrf
            <input type="hidden" name="lock_version" value="{{ $lock }}">
            <div class="form-field" style="flex:1">
                <label for="reopen_note">Alasan dibuka lagi (versi lama tetap tersimpan)</label>
                <input type="text" id="reopen_note" name="note" maxlength="1000" required>
            </div>
            <button type="submit" class="customer-btn">Buka untuk Revisi</button>
        </form>
    </section>
@endif

@if ($diagnosis && $status !== DiagnosisStatus::BelumDimulai)
    <section class="customers-card customer-form-card">
        <p class="field-label">FOTO DIAGNOSIS ({{ $photos->count() }}/{{ AdditionalPhotoService::MAX_DIAGNOSIS_PHOTOS }})</p>
        @if ($photos->isNotEmpty())
            <div class="photo-grid">
                @foreach ($photos as $photo)
                    <a href="{{ route($photoRoute, [$order, $photo]) }}" target="_blank" rel="noopener">
                        <img src="{{ route($photoRoute, [$order, $photo]) }}" alt="Foto diagnosis {{ $loop->iteration }}" loading="lazy" style="max-width:140px">
                    </a>
                @endforeach
            </div>
        @else
            <p class="customers-description">Belum ada foto diagnosis.</p>
        @endif
        @if ($editable && $photos->count() < AdditionalPhotoService::MAX_DIAGNOSIS_PHOTOS)
            <form method="POST" action="{{ route($prefix.'.foto', $order) }}" enctype="multipart/form-data" class="lookup-form" style="margin-top:12px">
                @csrf
                <div class="form-field">
                    <label for="diagnosis_photos">Tambah foto (JPG/PNG ≤ 5 MB)</label>
                    <input type="file" id="diagnosis_photos" name="photos[]" accept="image/jpeg,image/png" multiple required>
                </div>
                <button type="submit" class="customer-btn">Unggah</button>
            </form>
            <p class="form-hint">Simpan draft dulu sebelum unggah foto agar isian tidak hilang.</p>
        @endif
    </section>
@endif

@if ($versions->isNotEmpty())
    <section class="customers-card customer-form-card">
        <p class="field-label">RIWAYAT VERSI</p>
        @foreach ($versions as $version)
            <details class="version-item" @if ($loop->first) open @endif>
                <summary><strong>Versi {{ $version->version_number }}</strong> · {{ $version->source === 'admin' ? 'Admin' : 'Teknisi' }} ({{ $version->editor->name }}) <span class="muted">· {{ $fmt($version->updated_at) }} WIB</span></summary>
                @include('diagnosis._content', ['version' => $version])
            </details>
        @endforeach
    </section>
@endif

@if ($showForm)
    <script type="application/json" @nonce id="part-aliases">@json(\App\Modules\Inventory\Queries\SparePartList::ALIASES)</script>
    <script type="application/json" @nonce id="part-data" data-device="{{ $deviceLabel }}">@json($partData)</script>
    <template id="partRowTemplate">
        <tr>
            <td>{!! $combo('__i__', null) !!}</td>
            <td><input type="text" name="parts[__i__][manual_name]" maxlength="150" aria-label="Nama manual"></td>
            <td><input type="number" name="parts[__i__][quantity]" min="1" max="99" value="1" style="width:70px" aria-label="Jumlah"></td>
        </tr>
    </template>

    @push('scripts')
        <script @nonce>
        (function () {
            const form = document.getElementById('diagnosisForm');
            if (!form) return;

            const body = document.querySelector('#partRows tbody');
            const template = document.getElementById('partRowTemplate');
            let next = body.rows.length;
            document.getElementById('addPartRow').addEventListener('click', function () {
                if (next >= {{ \App\Modules\Diagnosis\Requests\SaveDiagnosisRequest::MAX_PARTS }}) return;
                body.insertAdjacentHTML('beforeend', template.innerHTML.replaceAll('__i__', String(next++)));
                body.lastElementChild.querySelector('[data-part-input]').focus();
                dirty = true;
            });

            let dirty = false;
            let submitting = false;
            form.addEventListener('input', () => { dirty = true; });

            // Harga pasang dari katalog (CR-UJI-9): jumlahkan sparepart terpilih; isi estimasi otomatis
            // selama estimasi masih kosong atau belum diketik manual. Tetap boleh diubah.
            const total = document.getElementById('estimated_total');
            const suggest = form.querySelector('[data-price-suggest]');
            const rupiah = n => 'Rp ' + n.toLocaleString('id-ID');
            let autoValue = null;
            function sumPrices() {
                let normal = 0, low = 0, count = 0, missing = 0;
                body.querySelectorAll('tr').forEach(function (tr) {
                    const part = byId[tr.querySelector('[data-part-id]').value];
                    if (!part) return;
                    const qty = Math.max(1, parseInt(tr.querySelector('input[type=number]').value || '1', 10));
                    if (part.price === null) { missing++; return; }
                    const min = part.min === null ? part.price : part.min;
                    normal += part.price * qty; low += min * qty; count++;
                });
                return { normal, low, count, missing };
            }
            function refreshSuggestion() {
                if (!total || !suggest) return;
                const s = sumPrices();
                if (s.count === 0 && s.missing === 0) { suggest.hidden = true; return; }
                let text = 'Harga pasang dari katalog: ' + rupiah(s.normal);
                if (s.low < s.normal) text += ' (nego min ' + rupiah(s.low) + ')';
                if (s.missing) text += ' · ' + s.missing + ' sparepart belum ada harga';
                suggest.textContent = text;
                suggest.hidden = false;
                const current = total.value.replace(/\D+/g, '');
                if (s.count > 0 && (current === '' || current === autoValue)) {
                    autoValue = String(s.normal);
                    total.value = autoValue;
                }
            }
            body.addEventListener('change', refreshSuggestion);
            const walkTotal = form.querySelector('[data-walk-total]');
            const syncWalk = () => {
                if (!walkTotal) return;
                const n = parseInt((total.value || '').replace(/\D+/g, ''), 10);
                walkTotal.textContent = n > 0 ? rupiah(n) + (form.estimated_duration.value ? ', ' + form.estimated_duration.value : '') : 'biaya belum diisi';
            };
            form.addEventListener('input', syncWalk);

            // Kotak ketik-lalu-klik (CR-UJI-21): semua kata cocok dari AWAL kata di nama/tipe HP, atau sebutan
            // sehari-harinya (iphone → ip, batre → batt). Yang cocok dengan HP pesanan di atas.
            const aliases = JSON.parse(document.getElementById('part-aliases').textContent);
            const dataEl = document.getElementById('part-data');
            const parts = JSON.parse(dataEl.textContent);
            const byId = Object.fromEntries(parts.map(p => [p.id, p]));
            const esc = t => String(t).replace(/[&<>"]/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;' }[c]));
            const tokensOf = p => p._t || (p._t = p.search.split(/[^a-z0-9]+/).filter(Boolean));
            const wordHits = (p, word) => [word, ...(aliases[word] || [])].some(w => tokensOf(p).some(t => t.startsWith(w)));
            function find(q) {
                const words = q.toLowerCase().split(/\s+/).filter(Boolean);
                const hits = words.length ? parts.filter(p => words.every(w => wordHits(p, w))) : parts.filter(p => p.ok);
                return hits.sort((a, b) => (b.ok - a.ok) || (b.has - a.has)).slice(0, 10);
            }
            function show(tr) {
                const input = tr.querySelector('[data-part-input]');
                const list = tr.querySelector('[data-part-results]');
                const found = find(input.value);
                const head = !input.value.trim() && found.length ? '<li class="usage-group">Cocok untuk ' + esc(dataEl.dataset.device) + '</li>' : '';
                list.innerHTML = found.length ? head + found.map((p, i) => '<li role="option" data-id="' + p.id + '" class="' + (i === 0 ? 'is-active' : '') + '">'
                    + '<span>' + (p.ok ? '<b class="usage-star" title="Cocok untuk HP ini">★</b> ' : '') + esc(p.name) + '</span><small>' + esc(p.meta) + '</small></li>').join('')
                    : (input.value.trim() ? '<li class="usage-none">Tidak ketemu. Coba kata lain, atau tulis manual di kolom sebelah.</li>' : '<li class="usage-none">Ketik nama sparepart, mis. "lcd", "batre".</li>');
                list.hidden = false;
            }
            function pick(tr, id) {
                const p = byId[id];
                if (!p) return;
                tr.querySelector('[data-part-id]').value = p.id;
                const input = tr.querySelector('[data-part-input]');
                input.value = p.name;
                input.classList.add('is-picked');
                tr.querySelector('[data-part-results]').hidden = true;
                dirty = true;
                refreshSuggestion();
            }
            body.addEventListener('focusin', e => { if (e.target.matches('[data-part-input]')) show(e.target.closest('tr')); });
            body.addEventListener('input', function (e) {
                if (!e.target.matches('[data-part-input]')) return;
                const tr = e.target.closest('tr');
                if (tr.querySelector('[data-part-id]').value) { tr.querySelector('[data-part-id]').value = ''; refreshSuggestion(); }
                e.target.classList.remove('is-picked');
                show(tr);
            });
            body.addEventListener('keydown', function (e) {
                if (!e.target.matches('[data-part-input]')) return;
                const tr = e.target.closest('tr');
                const items = [...tr.querySelectorAll('[data-part-results] li[data-id]')];
                let i = items.findIndex(li => li.classList.contains('is-active'));
                if (e.key === 'ArrowDown' || e.key === 'ArrowUp') {
                    e.preventDefault();
                    items[i] && items[i].classList.remove('is-active');
                    i = (i + (e.key === 'ArrowDown' ? 1 : -1) + items.length) % items.length;
                    items[i] && items[i].classList.add('is-active');
                } else if (e.key === 'Enter') {
                    e.preventDefault(); // jangan kirim form
                    if (items[i]) pick(tr, items[i].dataset.id);
                } else if (e.key === 'Escape') {
                    tr.querySelector('[data-part-results]').hidden = true;
                }
            });
            body.addEventListener('mousedown', function (e) {
                const li = e.target.closest('[data-part-results] li[data-id]');
                if (li) { e.preventDefault(); pick(li.closest('tr'), li.dataset.id); }
            });
            document.addEventListener('click', function (e) {
                if (!e.target.closest('.part-combo')) body.querySelectorAll('[data-part-results]').forEach(l => { l.hidden = true; });
            });
            body.addEventListener('input', function (e) { if (e.target.type === 'number') refreshSuggestion(); });
            refreshSuggestion();
            syncWalk();
            form.addEventListener('submit', () => { submitting = true; });
            window.addEventListener('beforeunload', function (event) {
                if (dirty && !submitting) { event.preventDefault(); event.returnValue = ''; }
            });

            // Simpan otomatis tiap 30 detik: hanya bila ada perubahan dan tab terlihat (keputusan 3a).
            const url = form.dataset.autosaveUrl;
            if (!url) return;
            const state = form.querySelector('[data-autosave-state]');
            const lockInput = form.querySelector('[data-lock-version]');
            let stopped = false;

            async function autosave() {
                if (stopped || !dirty || submitting || document.visibilityState !== 'visible') return;
                dirty = false;
                try {
                    const response = await fetch(url, {
                        method: 'POST',
                        headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
                        body: new FormData(form),
                        credentials: 'same-origin',
                    });
                    const data = await response.json().catch(() => ({}));
                    if (response.ok) {
                        lockInput.value = data.lock_version;
                        state.textContent = 'Draft tersimpan otomatis ' + data.saved_at + ' WIB.';
                        document.querySelectorAll('[data-diagnosis-status]').forEach(el => { el.textContent = data.status; });
                    } else if (response.status === 409) {
                        stopped = true;
                        state.textContent = data.message || 'Diagnosis diubah orang lain. Muat ulang halaman.';
                        state.style.color = '#b42318';
                    } else {
                        dirty = true;
                        state.textContent = data.message || 'Simpan otomatis gagal, coba Simpan Draft.';
                    }
                } catch (e) {
                    dirty = true;
                    state.textContent = 'Koneksi terputus, simpan otomatis dicoba lagi.';
                }
            }

            setInterval(autosave, 30000);
        })();
        </script>
    @endpush
@endif
