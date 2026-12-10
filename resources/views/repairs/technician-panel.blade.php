{{-- Panel perbaikan akun Teknisi (Slice 5B). Data dari RepairsServiceProvider. Hanya penugasan aktif. --}}
@php($repairing = $order->service_status === \App\Modules\Orders\Enums\ServiceStatus::DalamPerbaikan)
@if ($repairing || $usages->isNotEmpty() || $repairLogs->isNotEmpty())
    <section class="customers-card customer-form-card" id="perbaikan">
        <p class="field-label">PERBAIKAN</p>

        @if ($errors->hasAny(['items', 'items.*', 'repair', 'note']))
            <div class="customer-alert" role="alert">{{ $errors->first('items') ?: $errors->first('items.*') ?: $errors->first('repair') ?: $errors->first('note') }}</div>
        @endif

        @if ($awaitingCheck)
            <div class="customer-alert success" role="status" data-awaiting-check>
                Ditandai selesai{{ $repair?->doneBy ? ' oleh '.$repair->doneBy->name : '' }}. <strong>Menunggu cek Admin.</strong>
            </div>
        @elseif ($extraDamage)
            <div class="customer-alert" role="note">Kerusakan tambahan sudah dilaporkan. Kerjakan tambahan hanya setelah penawaran revisi disetujui pelanggan.</div>
        @endif

        @include('repairs._usages-table', ['showCost' => false, 'canReturn' => false])

        @if ($repairing && ! $awaitingCheck)
            @include('repairs._usage-form', ['usageRoute' => route('teknisi.pesanan.pemakaian', $order)])

            <p class="field-label" style="margin-top:20px">PERBAIKAN SELESAI</p>
            <form method="POST" action="{{ route('teknisi.pesanan.selesai', $order) }}" class="lookup-form">
                @csrf
                <div class="form-field" style="flex:1">
                    <label for="done_note">Catatan hasil (opsional)</label>
                    <input type="text" id="done_note" name="note" maxlength="1000" placeholder="Contoh: LCD diganti, sudah dites touchscreen dan kamera">
                </div>
                <button type="submit" class="customer-btn primary" data-confirm="Tandai perbaikan selesai? Status langsung jadi Siap Diambil dan pesanan keluar dari antrean.">
                    <i data-lucide="check-circle-2"></i><span>Perbaikan Selesai</span>
                </button>
            </form>

            <p class="field-label" style="margin-top:20px">LAPOR KERUSAKAN TAMBAHAN</p>
            <form method="POST" action="{{ route('teknisi.pesanan.kerusakan', $order) }}" class="lookup-form">
                @csrf
                <div class="form-field" style="flex:1">
                    <label for="extra_note">Kerusakan yang ditemukan</label>
                    <input type="text" id="extra_note" name="note" maxlength="1000" required placeholder="Contoh: konektor cas juga longgar, perlu ganti">
                </div>
                <button type="submit" class="customer-btn">Kirim ke Admin</button>
            </form>
            <p class="form-hint">Admin akan mengirim penawaran revisi ke pelanggan. Jangan kerjakan tambahan sebelum disetujui.</p>
        @endif

        @include('repairs._logs')
    </section>
@endif
