@extends('admin.pesanan.layout')

@php($tz = config('orders.number_timezone'))
@php($fmt = fn ($date) => $date->copy()->setTimezone($tz)->locale('id')->translatedFormat('j M Y, H:i'))
@php($fieldLabels = [
    'device_brand' => 'Merek', 'device_model' => 'Model', 'initial_need' => 'Kebutuhan awal',
    'complaint' => 'Keluhan', 'accessories' => 'Kelengkapan', 'physical_condition' => 'Kondisi fisik',
    'service_category_id' => 'Kategori', 'service_mode' => 'Mode layanan',
    'alt_phone' => 'Nomor alternatif', 'alt_contact_name' => 'Nama kontak alternatif',
])
@php($showValue = function ($field, $value) use ($categoryNames) {
    if ($value === null || $value === '') return '—';
    return match ($field) {
        'service_category_id' => $categoryNames[$value] ?? "#{$value}",
        'service_mode' => \App\Modules\Orders\Enums\ServiceMode::tryFrom($value)?->label() ?? $value,
        'alt_phone' => \App\Support\WhatsApp\WhatsAppNumber::display($value),
        default => $value,
    };
})

@section('title', 'Pesanan '.$order->order_number)
@section('heading', 'Detail Pesanan')

@section('content')

    <section class="detail-head">
        <div>
            <a href="{{ route('admin.pesanan') }}" class="customer-back">← Daftar Pesanan</a>
            <div class="detail-title">
                <h2>{{ $order->order_number }}</h2>
                <span class="pill pill-{{ $order->service_status->tone() }}">{{ $order->service_status->label() }}</span>
                @if ($order->priority === \App\Modules\Orders\Enums\Priority::Tinggi)
                    <span class="pill pill-danger">Prioritas {{ $order->priority->label() }}</span>
                @endif
                @include('partials.waiting-badge', ['order' => $order])
            </div>
            <p>Data penerimaan terkunci. Perubahan hanya lewat koreksi beralasan dan tercatat di riwayat.</p>
        </div>
        <div class="detail-actions">
            <a href="{{ route('admin.diagnosis.show', $order) }}" class="customer-btn">
                <i data-lucide="stethoscope"></i>
                <span>Diagnosis</span>
            </a>
            <a href="{{ route('admin.pesanan.koreksi', $order) }}" class="customer-btn ghost">
                <i data-lucide="pencil-line"></i>
                <span>Koreksi Data</span>
            </a>
        </div>
    </section>

    @if ($errors->any())
        <div class="customer-alert" role="alert">{{ $errors->first() }}</div>
    @endif

    <div class="detail-layout">
    <div class="detail-main">

    <section class="customers-card customer-form-card">
        <p class="field-label">DATA PENERIMAAN</p>
        <dl class="customer-detail">
            <div><dt>Prioritas</dt><dd>{{ $order->priority->label() }}</dd></div>
            <div>
                <dt>Pelanggan</dt>
                <dd><a href="{{ route('admin.pelanggan.show', $order->customer) }}">{{ $order->customer->name }}</a> · {{ $order->customer->displayPhone() }}</dd>
            </div>
            <div><dt>Perangkat</dt><dd>{{ $order->device_brand }} {{ $order->device_model }}</dd></div>
            @if (filled($order->initial_need))
            <div class="wide"><dt>Kebutuhan awal</dt><dd>{{ $order->initial_need }}</dd></div>
            @endif
            <div><dt>Kategori</dt><dd>{{ $order->serviceCategory?->name ?? '—' }}</dd></div>
            <div>
                <dt>Mode layanan</dt>
                <dd class="mode-switch">
                    <span>{{ $order->service_mode?->label() ?? '—' }}</span>
                    @unless ($order->service_status->isTerminal())
                        @php($nextMode = $order->service_mode === \App\Modules\Orders\Enums\ServiceMode::Ditunggu ? 'Ditinggal' : 'Ditunggu')
                        <form method="POST" action="{{ route('admin.pesanan.mode', $order) }}" class="inline-form">
                            @csrf
                            <button type="submit" class="customer-btn ghost small" data-confirm="Ubah mode layanan menjadi {{ $nextMode }}?">
                                <i data-lucide="repeat"></i><span>Ubah ke {{ $nextMode }}</span>
                            </button>
                        </form>
                    @endunless
                </dd>
            </div>
            <div class="wide"><dt>Keluhan</dt><dd>{{ $order->complaint }}</dd></div>
            <div><dt>Kelengkapan</dt><dd>{{ $order->accessories }}</dd></div>
            <div><dt>Kondisi fisik</dt><dd>{{ $order->physical_condition }}</dd></div>
            <div>
                <dt>Kontak alternatif</dt>
                <dd>
                    @if ($order->alt_phone)
                        {{ \App\Support\WhatsApp\WhatsAppNumber::display($order->alt_phone) }}
                        @if ($order->alt_contact_name) ({{ $order->alt_contact_name }}) @endif
                    @else
                        —
                    @endif
                </dd>
            </div>
            <div><dt>Diterima</dt><dd>{{ $fmt($order->created_at) }} WIB oleh {{ $order->receiver->name }}</dd></div>
            <div class="wide">
                <dt>Akses perangkat</dt>
                <dd>
                    {{ $order->deviceAccess?->method->label() ?? '—' }}
                    @if ($order->deviceAccess?->cleared_at)
                        <small>(nilai sudah dikosongkan {{ $fmt($order->deviceAccess->cleared_at) }})</small>
                    @endif
                    @if ($hasSecret)
                        {{-- Nilai tidak ada di HTML; diambil lewat POST no-store saat tombol ditekan (G1, AC-50). --}}
                        <button type="button" class="customer-btn ghost small" id="revealAccess"
                                data-url="{{ route('admin.pesanan.akses', $order) }}">
                            <i data-lucide="eye"></i> <span>Lihat</span>
                        </button>
                        <code id="accessValue" hidden></code>
                        <small class="form-hint">Setiap kali dilihat, aksi dicatat di audit keamanan.</small>
                    @endif
                </dd>
            </div>
        </dl>
    </section>

    {{-- Slice 5B: perbaikan & sparepart (Repairs) + pembelian khusus nota (Purchases), lewat view composer. --}}
    @include('repairs.admin-panel')
    @include('purchases.order-purchases')

    {{-- Slice 6: pembayaran & serah terima (modul Payments, view composer). --}}
    @include('payments.admin-panel')

    {{-- Slice 7B: garansi & klaim (modul Warranties, view composer). --}}
    @include('warranties.order-panel')


    {{-- FOTO: awal vs tambahan dibedakan (D2, G14, AC-49) --}}
    <section class="customers-card customer-form-card">
        <p class="field-label">FOTO PENERIMAAN ({{ $order->photos->count() }}/{{ \App\Modules\Orders\Services\AdditionalPhotoService::MAX_RECEPTION_PHOTOS }})</p>
        @if ($order->photos->isEmpty())
            <p class="customers-description">Belum ada foto. Tambahkan di bawah bila sempat.</p>
        @endif
        <div class="photo-grid">
            @foreach ($order->photos as $photo)
                <figure class="photo-item">
                    <a href="{{ route('admin.pesanan.foto', [$order, $photo]) }}" target="_blank" rel="noopener">
                        <img src="{{ route('admin.pesanan.foto', [$order, $photo]) }}" alt="Foto {{ $photo->is_initial ? 'awal' : 'tambahan' }} {{ $loop->iteration }}" loading="lazy">
                    </a>
                    <figcaption>
                        <span @class(['photo-badge', 'is-initial' => $photo->is_initial])>{{ $photo->is_initial ? 'Foto awal' : 'Foto tambahan' }}</span>
                        <small>{{ $fmt($photo->created_at) }} · {{ $photo->uploader->name }}</small>
                    </figcaption>
                </figure>
            @endforeach
        </div>

        @if ($order->photos->count() < \App\Modules\Orders\Services\AdditionalPhotoService::MAX_RECEPTION_PHOTOS)
            <form method="POST" action="{{ route('admin.pesanan.foto.store', $order) }}" enctype="multipart/form-data" class="lookup-form" style="margin-top:16px">
                @csrf
                <div class="form-field">
                    <label for="photos">Tambah foto (maks 5 sekali unggah, JPG/PNG ≤ 5 MB)</label>
                    <input type="file" id="photos" name="photos[]" accept="image/jpeg,image/png" multiple required>
                    @error('photos') <p class="field-error">{{ $message }}</p> @enderror
                    @foreach ($errors->get('photos.*') as $messages)
                        <p class="field-error">{{ $messages[0] }}</p>
                    @endforeach
                </div>
                <button type="submit" class="customer-btn">Unggah Foto Tambahan</button>
            </form>
        @endif
    </section>

    {{-- RIWAYAT: status, prioritas, koreksi (tanpa audit keamanan, tanpa nilai akses) --}}
    <section class="customers-card customer-form-card">
        <p class="field-label">RIWAYAT STATUS</p>
        <table class="history-table">
            <thead><tr><th>Waktu</th><th>Perubahan</th><th>Oleh</th><th>Catatan</th></tr></thead>
            <tbody>
                @foreach ($order->statusHistories as $history)
                    <tr>
                        <td>{{ $fmt($history->created_at) }}</td>
                        <td>{{ $history->from_status?->label() ?? 'Dibuat' }} → {{ $history->to_status->label() }}</td>
                        <td>{{ $history->changer->name }}</td>
                        <td>{{ $history->note ?? '—' }}</td>
                    </tr>
                @endforeach
            </tbody>
        </table>

        @if ($order->priorityChanges->isNotEmpty())
            <p class="field-label" style="margin-top:20px">RIWAYAT PRIORITAS</p>
            <table class="history-table">
                <thead><tr><th>Waktu</th><th>Perubahan</th><th>Oleh</th></tr></thead>
                <tbody>
                    @foreach ($order->priorityChanges as $change)
                        <tr>
                            <td>{{ $fmt($change->created_at) }}</td>
                            <td>{{ $change->from_priority->label() }} → {{ $change->to_priority->label() }}</td>
                            <td>{{ $change->changer->name }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        @endif

        <p class="field-label" style="margin-top:20px">RIWAYAT KOREKSI</p>
        @if ($order->corrections->isEmpty())
            <p class="customers-description">Belum ada koreksi.</p>
        @else
            <div class="history-table-wrap">
                <table class="history-table">
                    <thead><tr><th>Waktu</th><th>Field</th><th>Sebelum</th><th>Sesudah</th><th>Alasan</th><th>Oleh</th></tr></thead>
                    <tbody>
                        @foreach ($order->corrections as $correction)
                            <tr>
                                <td>{{ $fmt($correction->created_at) }}</td>
                                <td>{{ $fieldLabels[$correction->field] ?? $correction->field }}</td>
                                <td>{{ $showValue($correction->field, $correction->old_value) }}</td>
                                <td>{{ $showValue($correction->field, $correction->new_value) }}</td>
                                <td>{{ $correction->reason }}</td>
                                <td>{{ $correction->corrector->name }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    </section>

    </div>{{-- /detail-main --}}

    <aside class="detail-side">
    {{-- AKSI ADMIN (3.2.6): penugasan, status, prioritas --}}
    <section class="customers-card customer-form-card">
        <p class="field-label">PENUGASAN & STATUS</p>

        <p class="customers-description">
            Teknisi aktif:
            <strong>{{ $activeAssignment?->technician->name ?? 'Belum ditugaskan' }}</strong>
            @if ($activeAssignment) <small>sejak {{ $fmt($activeAssignment->started_at) }}</small> @endif
        </p>

        @error('technician_id') <p class="field-error">{{ $message }}</p> @enderror
        @error('status') <p class="field-error">{{ $message }}</p> @enderror
        @error('note') <p class="field-error">{{ $message }}</p> @enderror
        @error('priority') <p class="field-error">{{ $message }}</p> @enderror

        <div class="form-grid">
            @if ($technicians->isNotEmpty())
                <form method="POST" action="{{ route('admin.pesanan.penugasan', $order) }}" class="lookup-form">
                    @csrf
                    <div class="form-field">
                        <label for="technician_id">{{ $activeAssignment ? 'Ganti teknisi' : 'Tugaskan teknisi' }}</label>
                        <select id="technician_id" name="technician_id" required>
                            <option value="">— Pilih —</option>
                            @foreach ($technicians as $technician)
                                <option value="{{ $technician->id }}" @disabled($activeAssignment?->technician_id === $technician->id)>{{ $technician->name }}</option>
                            @endforeach
                        </select>
                    </div>
                    <button type="submit" class="customer-btn">Simpan</button>
                </form>
            @elseif (! $order->service_status->isTerminal())
                <p class="customers-description">Belum ada akun Teknisi aktif di cabang ini.</p>
            @endif

            @unless ($order->service_status->isTerminal())
                <form method="POST" action="{{ route('admin.pesanan.prioritas', $order) }}" class="lookup-form">
                    @csrf
                    <div class="form-field">
                        <label for="priority_select">Prioritas</label>
                        <select id="priority_select" name="priority">
                            @foreach ($priorities as $priority)
                                <option value="{{ $priority->value }}" @selected($order->priority === $priority)>{{ $priority->label() }}</option>
                            @endforeach
                        </select>
                    </div>
                    <button type="submit" class="customer-btn">Ubah</button>
                </form>
            @endunless
        </div>

        @if ($order->service_status === \App\Modules\Orders\Enums\ServiceStatus::BaruDicatat)
            <p class="form-hint" data-auto-status style="margin-top:14px">Antre. Status otomatis menjadi <strong>Dalam Pemeriksaan</strong> saat teknisi menekan Mulai Diagnosis.</p>
        @endif
        @foreach ($nextStatuses as $next)
            @if ($next === \App\Modules\Orders\Enums\ServiceStatus::Dibatalkan)
                <form method="POST" action="{{ route('admin.pesanan.status', $order) }}" class="lookup-form" style="margin-top:14px"
                      data-confirm="Batalkan pesanan ini? Penugasan ditutup dan PIN dikosongkan.">
                    @csrf
                    <input type="hidden" name="status" value="{{ $next->value }}">
                    <div class="form-field">
                        <label for="cancel_note">Alasan pembatalan <span aria-hidden="true">*</span></label>
                        <input type="text" id="cancel_note" name="note" maxlength="1000" required value="{{ old('note') }}">
                    </div>
                    @if ($order->service_status === \App\Modules\Orders\Enums\ServiceStatus::DalamPerbaikan)
                        {{-- §16.10 (4a): biaya tetap ditagih ditentukan Admin; sparepart utuh dikembalikan lewat panel Perbaikan. --}}
                        <div class="form-field">
                            <label for="cancellation_fee">Biaya yang tetap ditagih (Rp) <span aria-hidden="true">*</span></label>
                            <input type="text" inputmode="numeric" id="cancellation_fee" name="cancellation_fee" maxlength="15" required value="{{ old('cancellation_fee') }}" placeholder="0">
                            @error('cancellation_fee') <p class="field-error">{{ $message }}</p> @enderror
                        </div>
                    @endif
                    <button type="submit" class="customer-btn ghost">Batalkan Pesanan</button>
                </form>
            @else
                <form method="POST" action="{{ route('admin.pesanan.status', $order) }}" style="margin-top:14px">
                    @csrf
                    <input type="hidden" name="status" value="{{ $next->value }}">
                    <button type="submit" class="customer-btn primary">Ubah ke {{ $next->label() }}</button>
                </form>
            @endif
        @endforeach

        @if ($order->assignments->isNotEmpty())
            <p class="field-label" style="margin-top:20px">RIWAYAT PENUGASAN</p>
            <table class="history-table">
                <thead><tr><th>Teknisi</th><th>Mulai</th><th>Berakhir</th><th>Alasan</th></tr></thead>
                <tbody>
                    @foreach ($order->assignments as $assignment)
                        <tr>
                            <td>{{ $assignment->technician->name }}</td>
                            <td>{{ $fmt($assignment->started_at) }}</td>
                            <td>{{ $assignment->ended_at ? $fmt($assignment->ended_at) : 'Aktif' }}</td>
                            <td>{{ $assignment->end_reason ? str_replace('_', ' ', $assignment->end_reason) : '—' }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        @endif
    </section>

    {{-- Slice 4: update untuk pelanggan; data dari modul Tracking lewat view composer. --}}
    @include('tracking.admin-publications')
    </aside>
    </div>{{-- /detail-layout --}}

@endsection

@push('scripts')
<script @nonce>
document.addEventListener('DOMContentLoaded', function () {
    const button = document.getElementById('revealAccess');
    if (!button) return;

    const output = document.getElementById('accessValue');
    const token = document.querySelector('meta[name="csrf-token"]')?.content
        || '{{ csrf_token() }}';

    button.addEventListener('click', async function () {
        if (!output.hidden) {
            output.hidden = true;
            output.textContent = '';
            button.querySelector('span').textContent = 'Lihat';
            return;
        }

        button.disabled = true;
        try {
            const response = await fetch(button.dataset.url, {
                method: 'POST',
                headers: { 'X-CSRF-TOKEN': token, 'Accept': 'application/json' },
                credentials: 'same-origin',
                cache: 'no-store',
            });
            if (!response.ok) throw new Error();
            const data = await response.json();
            output.textContent = data.value;
            output.hidden = false;
            button.querySelector('span').textContent = 'Sembunyikan';
            // Sembunyikan otomatis agar tidak tertinggal di layar.
            setTimeout(() => { output.hidden = true; output.textContent = ''; button.querySelector('span').textContent = 'Lihat'; }, 30000);
        } catch (e) {
            alert('Nilai akses tidak dapat ditampilkan.');
        } finally {
            button.disabled = false;
        }
    });
});
</script>
@endpush
