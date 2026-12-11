{{-- Panel perbaikan Admin (Slice 5B). Data dari RepairsServiceProvider. --}}
@php($repairing = $order->service_status === \App\Modules\Orders\Enums\ServiceStatus::DalamPerbaikan)
@if ($repairing || $usages->isNotEmpty() || $repairLogs->isNotEmpty())
    <section class="customers-card customer-form-card" id="perbaikan">
        <p class="field-label">PERBAIKAN &amp; SPAREPART</p>

        @if ($errors->hasAny(['items', 'items.*', 'repair', 'note', 'quantity', 'reason']))
            <div class="customer-alert" role="alert">{{ $errors->first('items') ?: $errors->first('items.*') ?: $errors->first('repair') ?: $errors->first('note') ?: $errors->first('quantity') ?: $errors->first('reason') }}</div>
        @endif

        @if ($extraDamage)
            <div class="customer-alert" role="alert" data-extra-damage>
                <strong>Kerusakan tambahan dilaporkan:</strong> {{ $extraDamage->note }}
                — <a href="{{ route('admin.diagnosis.show', $order) }}#penawaran">Kirim penawaran revisi</a>
            </div>
        @endif

        @if ($awaitingCheck)
            <div class="customer-alert success" role="status" data-awaiting-check>
                Teknisi menandai perbaikan selesai{{ $repair?->doneBy ? ' ('.$repair->doneBy->name.')' : '' }}. Cek hasilnya, lalu:
            </div>
            <div style="display:flex;gap:12px;flex-wrap:wrap;align-items:flex-end;margin:8px 0 4px">
                <form method="POST" action="{{ route('admin.pesanan.siap-diambil', $order) }}">
                    @csrf
                    <button type="submit" class="customer-btn primary" data-confirm="Ubah status ke Siap Diambil? Penugasan teknisi berakhir.">
                        <i data-lucide="package-check"></i><span>Siap Diambil</span>
                    </button>
                </form>
                <form method="POST" action="{{ route('admin.pesanan.kembalikan', $order) }}" class="lookup-form" style="flex:1">
                    @csrf
                    <div class="form-field" style="flex:1">
                        <label for="return_note">Belum beres? Kembalikan ke teknisi</label>
                        <input type="text" id="return_note" name="note" maxlength="1000" required placeholder="Contoh: speaker masih sember">
                    </div>
                    <button type="submit" class="customer-btn">Kembalikan</button>
                </form>
            </div>
        @endif

        @include('repairs._usages-table', ['showCost' => true, 'canReturn' => true])

        @if ($repairing && ! $awaitingCheck)
            @include('repairs._usage-form', ['usageRoute' => route('admin.pesanan.pemakaian', $order), 'usageTitle' => 'CATAT PEMAKAIAN SPAREPART'])
            <form method="POST" action="{{ route('admin.pesanan.selesai', $order) }}" class="lookup-form" style="margin-top:16px">
                @csrf
                <div class="form-field" style="flex:1">
                    <label for="admin_done_note">Tandai perbaikan selesai (bila dikerjakan tanpa akun teknisi) — langsung Siap Diambil</label>
                    <input type="text" id="admin_done_note" name="note" maxlength="1000" placeholder="Catatan hasil (opsional)">
                </div>
                <button type="submit" class="customer-btn ghost">Tandai Selesai</button>
            </form>
        @endif
        <p class="form-hint">Butuh beli sparepart mendadak? <a href="{{ route('admin.pembelian.create', ['nota' => $order->order_number]) }}">Catat pembelian untuk nota ini</a>.</p>

        @include('repairs._logs')
    </section>
@endif
