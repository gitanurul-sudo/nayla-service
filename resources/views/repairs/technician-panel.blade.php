{{-- Panel perbaikan akun Teknisi (Slice 5B; CR-UJI-19 dibuat bertahap untuk orang awam):
     ① sparepart yang dipakai → ② tandai selesai → (bila perlu) lapor kerusakan lain. Hanya penugasan aktif. --}}
@php
    $repairing = $order->service_status === \App\Modules\Orders\Enums\ServiceStatus::DalamPerbaikan;
    $tzP = config('orders.number_timezone');
    $canWork = $repairing && ! $awaitingCheck;
@endphp
@if ($repairing || $usages->isNotEmpty() || $repairLogs->isNotEmpty())
    <section class="customers-card customer-form-card repair-steps" id="perbaikan">
        <div class="repair-steps-head">
            <p class="field-label">PERBAIKAN</p>
            @if ($canWork)
                <p class="repair-steps-intro">Ikuti dari atas: catat sparepart yang dipakai, lalu tandai selesai.</p>
            @endif
        </div>

        @if ($errors->hasAny(['items', 'items.*', 'repair', 'note']))
            <div class="customer-alert" role="alert">{{ $errors->first('items') ?: $errors->first('items.*') ?: $errors->first('repair') ?: $errors->first('note') }}</div>
        @endif

        @if ($awaitingCheck)
            <div class="customer-alert success" role="status" data-awaiting-check>
                ✓ Sudah ditandai selesai{{ $repair?->doneBy ? ' oleh '.$repair->doneBy->name : '' }}. <strong>Menunggu cek Admin.</strong>
            </div>
        @elseif ($extraDamage)
            <div class="customer-alert" role="note"><strong>Kerusakan lain sudah dilaporkan.</strong> Tunggu Admin dapat persetujuan pelanggan dulu sebelum mengerjakan tambahan.</div>
        @endif

        {{-- ① Sparepart --}}
        <div class="repair-step">
            <span class="repair-step-no" aria-hidden="true">1</span>
            <div class="repair-step-body">
                <h3>Sparepart yang dipakai</h3>
                @if ($usages->isEmpty())
                    <p class="repair-step-hint">Belum ada. {{ $canWork ? 'Kalau memakai sparepart, catat di bawah. Tidak pakai sparepart? Langsung ke langkah 2.' : '' }}</p>
                @else
                    <ul class="repair-used">
                        @foreach ($usages as $usage)
                            <li data-usage="{{ $usage->id }}">
                                <i data-lucide="check" aria-hidden="true"></i>
                                <span class="repair-used-name">{{ $usage->sparePart->name }}</span>
                                <b>{{ $usage->netQuantity() }} pcs</b>
                                <small>{{ $usage->created_at->copy()->setTimezone($tzP)->locale('id')->translatedFormat('j M, H:i') }}@if ($usage->returned_quantity) · {{ $usage->returned_quantity }} dikembalikan @endif</small>
                            </li>
                        @endforeach
                    </ul>
                @endif

                @if ($canWork)
                    @include('repairs._usage-form', ['usageRoute' => route('teknisi.pesanan.pemakaian', $order), 'usageTitle' => $usages->isEmpty() ? null : 'TAMBAH SPAREPART LAIN'])
                    <p class="repair-step-hint">Stok toko langsung berkurang setelah disimpan. Salah catat? Bilang ke Admin.</p>
                @endif
            </div>
        </div>

        @if ($canWork)
            {{-- ② Selesai --}}
            <div class="repair-step">
                <span class="repair-step-no" aria-hidden="true">2</span>
                <div class="repair-step-body">
                    <h3>Sudah selesai diperbaiki?</h3>
                    <form method="POST" action="{{ route('teknisi.pesanan.selesai', $order) }}" class="repair-done">
                        @csrf
                        <label for="done_note" class="repair-step-hint">Catatan untuk Admin (boleh kosong)</label>
                        <input type="text" id="done_note" name="note" maxlength="1000" placeholder="mis. LCD sudah diganti, layar & kamera sudah dicek">
                        <button type="submit" class="customer-btn primary repair-done-btn" data-confirm="Tandai selesai? HP jadi Siap Diambil dan keluar dari antrean.">
                            <i data-lucide="check-circle-2"></i><span>Selesai — HP siap diambil</span>
                        </button>
                    </form>
                </div>
            </div>

            {{-- Kerusakan lain (jarang) --}}
            <details class="repair-extra" @if ($errors->has('note') && old('note')) open @endif>
                <summary><i data-lucide="triangle-alert" aria-hidden="true"></i> Ketemu kerusakan lain? Lapor ke Admin</summary>
                <form method="POST" action="{{ route('teknisi.pesanan.kerusakan', $order) }}" class="repair-extra-form">
                    @csrf
                    <label for="extra_note" class="repair-step-hint">Tulis kerusakan yang ditemukan. Admin akan tanya pelanggan dulu — <strong>jangan dikerjakan sebelum disetujui.</strong></label>
                    <input type="text" id="extra_note" name="note" maxlength="1000" required placeholder="mis. konektor cas juga longgar, perlu ganti">
                    <button type="submit" class="customer-btn">Kirim ke Admin</button>
                </form>
            </details>
        @endif

        @if ($repairLogs->isNotEmpty())
            <details class="repair-history">
                <summary>Riwayat perbaikan ({{ $repairLogs->count() }})</summary>
                @include('repairs._logs')
            </details>
        @endif
    </section>
@endif
