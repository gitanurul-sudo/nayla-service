{{-- Panel perbaikan Admin (Slice 5B; CR-UJI-23: dibuat bertahap seperti panel Teknisi). Data dari RepairsServiceProvider. --}}
@php
    $repairing = $order->service_status === \App\Modules\Orders\Enums\ServiceStatus::DalamPerbaikan;
    $tzU = config('orders.number_timezone');
    $rupiahU = fn ($n) => 'Rp '.number_format($n, 0, ',', '.');
    $partsCost = $usages->sum(fn ($u) => (int) $u->unit_cost * $u->netQuantity());
@endphp
@if ($repairing || $usages->isNotEmpty() || $repairLogs->isNotEmpty())
    <section class="customers-card customer-form-card repair-steps" id="perbaikan">
        <p class="field-label">PERBAIKAN &amp; SPAREPART</p>

        @if ($errors->hasAny(['items', 'items.*', 'repair', 'note', 'quantity', 'reason']))
            <div class="customer-alert" role="alert">{{ $errors->first('items') ?: $errors->first('items.*') ?: $errors->first('repair') ?: $errors->first('note') ?: $errors->first('quantity') ?: $errors->first('reason') }}</div>
        @endif

        @if ($extraDamage)
            <div class="customer-alert" role="alert" data-extra-damage>
                <strong>Teknisi menemukan kerusakan lain:</strong> {{ $extraDamage->note }}
                — <a href="{{ route('admin.diagnosis.show', $order) }}#penawaran">Kirim penawaran revisi ke pelanggan</a>
            </div>
        @endif

        @if ($awaitingCheck)
            {{-- Teknisi sudah selesai: tugas Admin paling penting, taruh paling atas. --}}
            <div class="repair-check" data-awaiting-check>
                <p class="repair-check-title"><i data-lucide="bell-ring" aria-hidden="true"></i>
                    Teknisi bilang sudah selesai{{ $repair?->doneBy ? ' ('.$repair->doneBy->name.')' : '' }}. Cek HP-nya dulu.</p>
                <p class="repair-check-note">Catatan teknisi ada di "Riwayat perbaikan" di bawah.</p>
                <div class="repair-check-actions">
                    <form method="POST" action="{{ route('admin.pesanan.siap-diambil', $order) }}">
                        @csrf
                        <button type="submit" class="customer-btn primary repair-done-btn" data-confirm="Ubah status ke Siap Diambil? Penugasan teknisi berakhir.">
                            <i data-lucide="package-check"></i><span>Sudah oke — Siap Diambil</span>
                        </button>
                    </form>
                    <details class="repair-extra">
                        <summary><i data-lucide="undo-2" aria-hidden="true"></i> Belum beres? Kembalikan ke teknisi</summary>
                        <form method="POST" action="{{ route('admin.pesanan.kembalikan', $order) }}" class="repair-extra-form">
                            @csrf
                            <label for="return_note" class="form-hint">Apa yang masih kurang?</label>
                            <input type="text" id="return_note" name="note" maxlength="1000" required placeholder="Contoh: speaker masih sember">
                            <button type="submit" class="customer-btn">Kembalikan</button>
                        </form>
                    </details>
                </div>
            </div>
        @endif

        <h3 class="repair-sub">Sparepart yang dipakai
            @if ($usages->isNotEmpty())<small>modal {{ $rupiahU($partsCost) }}</small>@endif
        </h3>
        @if ($usages->isEmpty())
            <p class="repair-step-hint">Belum ada sparepart dicatat.</p>
        @else
            <ul class="repair-used repair-used-admin">
                @foreach ($usages as $usage)
                    <li data-usage="{{ $usage->id }}">
                        <i data-lucide="check" aria-hidden="true"></i>
                        <span class="repair-used-name">{{ $usage->sparePart->name }}
                            <small>{{ $usage->created_at->copy()->setTimezone($tzU)->locale('id')->translatedFormat('j M, H:i') }} · {{ $usage->creator->name }}</small>
                            @foreach ($usage->returns as $return)
                                <small class="repair-returned">↩ {{ $return->quantity }} pcs {{ $return->to_damaged ? 'ke stok rusak' : 'kembali ke stok' }} — {{ $return->reason }} ({{ $return->creator->name }})</small>
                            @endforeach
                        </span>
                        <b>{{ $usage->netQuantity() }} pcs</b>
                        <small>{{ $usage->unit_cost === null ? 'modal —' : $rupiahU($usage->unit_cost) }}</small>
                        @if ($usage->netQuantity() > 0)
                            <details class="repair-return">
                                <summary>Kembalikan</summary>
                                <form method="POST" action="{{ route('admin.pesanan.pemakaian.kembali', [$order, $usage]) }}" class="repair-return-form">
                                    @csrf
                                    <input type="hidden" name="submission_token" value="{{ \Illuminate\Support\Str::uuid() }}">
                                    <label>Jumlah
                                        <input type="number" name="quantity" min="1" max="{{ $usage->netQuantity() }}" value="{{ $usage->netQuantity() }}" required>
                                    </label>
                                    <label>Kembali ke
                                        <select name="to_damaged">
                                            <option value="0">Stok (masih bagus)</option>
                                            <option value="1">Stok rusak</option>
                                        </select>
                                    </label>
                                    <label class="wide">Alasan
                                        <input type="text" name="reason" maxlength="500" placeholder="Contoh: salah catat / tidak jadi dipakai" required>
                                    </label>
                                    <button type="submit" class="customer-btn">Kembalikan</button>
                                </form>
                            </details>
                        @endif
                    </li>
                @endforeach
            </ul>
        @endif

        @if ($repairing && ! $awaitingCheck)
            @include('repairs._usage-form', ['usageRoute' => route('admin.pesanan.pemakaian', $order), 'usageTitle' => 'TAMBAH SPAREPART'])

            <details class="repair-extra">
                <summary><i data-lucide="circle-check" aria-hidden="true"></i> Dikerjakan tanpa akun teknisi? Tandai selesai</summary>
                <form method="POST" action="{{ route('admin.pesanan.selesai', $order) }}" class="repair-extra-form">
                    @csrf
                    <label for="admin_done_note" class="form-hint">Status langsung jadi Siap Diambil.</label>
                    <input type="text" id="admin_done_note" name="note" maxlength="1000" placeholder="Catatan hasil (boleh kosong)">
                    <button type="submit" class="customer-btn">Tandai Selesai</button>
                </form>
            </details>
        @endif

        <p class="form-hint repair-buy">Butuh beli sparepart mendadak? <a href="{{ route('admin.pembelian.create', ['nota' => $order->order_number]) }}">Catat pembelian untuk nota ini</a>.</p>

        @if ($repairLogs->isNotEmpty())
            <details class="repair-history">
                <summary>Riwayat perbaikan ({{ $repairLogs->count() }})</summary>
                @include('repairs._logs')
            </details>
        @endif
    </section>
@endif
