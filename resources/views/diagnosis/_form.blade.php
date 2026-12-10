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
        $label = $part->name.' — '.($mine > 0 ? "stok {$mine}" : 'Habis');
        if ($isAdmin) {
            $others = collect($otherBranchStock->get($part->id, []))
                ->reject(fn ($row) => $row['branch_id'] === auth()->user()->branch_id || $row['available'] < 1)
                ->map(fn ($row) => $row['code'].' '.$row['available']);
            if ($others->isNotEmpty()) {
                $label .= ' · cabang lain: '.$others->join(', ');
            }
        }
        if (! $part->is_active) {
            $label .= ' (nonaktif)';
        }

        return $label;
    };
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
                </div>
                <div class="form-field">
                    <label for="estimated_duration">Estimasi durasi <span aria-hidden="true">*</span></label>
                    <input type="text" id="estimated_duration" name="estimated_duration" maxlength="100"
                           value="{{ old('estimated_duration', $current?->estimated_duration) }}" placeholder="Contoh: 2 jam / 1 hari">
                </div>
            </div>

            <p class="field-label" style="margin-top:16px">KEBUTUHAN SPAREPART (opsional, stok tidak dipotong)</p>
            <table class="history-table part-rows" id="partRows">
                <thead><tr><th>Dari katalog</th><th>atau nama manual (belum ada di katalog)</th><th>Jumlah</th></tr></thead>
                <tbody>
                    @foreach ($rows as $i => $row)
                        <tr>
                            <td>
                                <select name="parts[{{ $i }}][spare_part_id]" aria-label="Sparepart baris {{ $i + 1 }}">
                                    <option value="">— Pilih —</option>
                                    @foreach ($partOptions as $part)
                                        <option value="{{ $part->id }}" @selected((int) ($row['spare_part_id'] ?? 0) === $part->id)>{{ $optionLabel($part) }}</option>
                                    @endforeach
                                </select>
                            </td>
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

            @if ($editable && $order->service_mode === \App\Modules\Orders\Enums\ServiceMode::Ditunggu)
                {{-- Pelanggan menunggu di toko: sampaikan langsung, catat jawabannya, tanpa kirim ke Admin. --}}
                <div class="walkin-panel" data-walkin>
                    <p class="walkin-title"><span class="pill pill-warning">Ditunggu</span> Pelanggan menunggu di toko</p>
                    <p class="form-hint">Sampaikan temuan &amp; estimasi biaya langsung ke pelanggan, lalu catat jawabannya di sini. Tidak perlu kirim ke Admin.</p>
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
    <template id="partRowTemplate">
        <tr>
            <td>
                <select name="parts[__i__][spare_part_id]" aria-label="Sparepart">
                    <option value="">— Pilih —</option>
                    @foreach ($partOptions as $part)
                        <option value="{{ $part->id }}">{{ $optionLabel($part) }}</option>
                    @endforeach
                </select>
            </td>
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
                dirty = true;
            });

            let dirty = false;
            let submitting = false;
            form.addEventListener('input', () => { dirty = true; });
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
