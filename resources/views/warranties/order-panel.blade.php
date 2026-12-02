{{-- Garansi & klaim di detail pesanan Admin (Slice 7B). Data dari WarrantiesServiceProvider. --}}
@php
    use App\Modules\Orders\Enums\ServiceStatus;
    use App\Modules\Warranties\Enums\ClaimDecision;
    use App\Modules\Warranties\Queries\WarrantyBoard;

    $fmtW = fn ($date) => $date->locale('id')->translatedFormat('j M Y');
    $pendingClaim = $claims->isNotEmpty() && $claims->every(fn ($c) => $c->decision === ClaimDecision::Menunggu);
    $activeItems = $warrantyItems->filter(fn ($item) => $item->isActive());
@endphp

@if ($claims->isNotEmpty() || $warrantyItems->isNotEmpty())
    <section class="customers-card customer-form-card" id="garansi">
        @if ($claims->isNotEmpty())
            <p class="field-label">KLAIM GARANSI <span data-claim-badge>GARANSI</span> · NOTA ASAL
                @if ($source)
                    @if ((int) $source->branch_id === $ownBranchId)
                        <a href="{{ route('admin.pesanan.show', $source->id) }}">{{ $source->order_number }}</a>
                    @else
                        <span data-cross-branch-source>{{ $source->order_number }} (cabang {{ $source->branch?->code }})</span>
                    @endif
                @endif
            </p>
            @if ($errors->hasAny(['decision', 'decision_note']))
                <div class="customer-alert" role="alert">{{ $errors->first('decision') ?: $errors->first('decision_note') }}</div>
            @endif
            <table class="history-table">
                <thead><tr><th>Item</th><th>Klaim</th><th>Berlaku s/d</th><th>Alasan pengecualian</th><th>Keputusan</th></tr></thead>
                <tbody>
                    @foreach ($claims as $claim)
                        <tr>
                            <td>{{ $claim->item->label }}</td>
                            <td data-claim-number>Klaim ke-{{ $claim->claim_number }}</td>
                            <td>{{ $fmtW($claim->item->ends_on) }}</td>
                            <td>{{ $claim->exception_reason ?? '—' }}</td>
                            <td data-claim-decision>{{ $claim->decision->label() }}@if ($claim->decision_note) — {{ $claim->decision_note }}@endif</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>

            @if ($pendingClaim)
                <p class="customers-description" style="margin-top:12px">Putuskan setelah teknisi memeriksa dan diagnosis disetujui. Valid → gratis (tagihan Rp 0), stok & modal sparepart tetap dicatat. Tidak valid → lanjut penawaran berbayar biasa atau batalkan.</p>
                <div class="lookup-form" style="flex-wrap:wrap">
                    <form method="POST" action="{{ route('admin.pesanan.klaim-garansi', $order) }}"
                          onsubmit="return confirm('Klaim valid? Pesanan lanjut Dalam Perbaikan dengan tagihan Rp 0.')">
                        @csrf
                        <input type="hidden" name="decision" value="valid">
                        <button type="submit" class="customer-btn primary" @disabled($order->service_status !== ServiceStatus::DalamPemeriksaan)>Klaim Valid (Gratis)</button>
                    </form>
                    <form method="POST" action="{{ route('admin.pesanan.klaim-garansi', $order) }}" class="lookup-form" style="flex:1">
                        @csrf
                        <input type="hidden" name="decision" value="tidak_valid">
                        <div class="form-field" style="flex:1;min-width:220px">
                            <label for="decision_note">Alasan tidak valid</label>
                            <input type="text" id="decision_note" name="decision_note" maxlength="500" required placeholder="Contoh: bekas jatuh / masa garansi habis">
                        </div>
                        <button type="submit" class="customer-btn">Tidak Valid</button>
                    </form>
                </div>
            @endif
        @else
            <p class="field-label">GARANSI</p>
            <table class="history-table">
                <thead><tr><th>Item</th><th>Masa</th><th>Berlaku s/d</th><th>Status</th><th>Klaim</th></tr></thead>
                <tbody>
                    @foreach ($warrantyItems as $item)
                        <tr data-warranty-item>
                            <td>{{ $item->label }}{{ $item->quantity > 1 ? ' ×'.$item->quantity : '' }}</td>
                            <td>{{ $item->days }} hari</td>
                            <td>{{ $fmtW($item->ends_on) }}</td>
                            <td>{{ $item->isActive() ? 'Aktif' : 'Habis' }}</td>
                            <td>
                                @forelse ($claimHistory->where('warranty_item_id', $item->id) as $history)
                                    @if ($history['branch_id'] === $ownBranchId)
                                        <a href="{{ route('admin.pesanan.show', $history['claim_order_id']) }}">Ke-{{ $history['claim_number'] }} ({{ $history['order_number'] }}, {{ mb_strtolower($history['decision']->label()) }})</a><br>
                                    @else
                                        <span data-cross-branch-claim>Ke-{{ $history['claim_number'] }} ({{ $history['order_number'] }} · cabang {{ $history['branch_code'] }}, {{ mb_strtolower($history['decision']->label()) }})</span><br>
                                    @endif
                                @empty
                                    —
                                @endforelse
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>

            @if ($order->service_status === ServiceStatus::Selesai && $activeItems->isNotEmpty())
                <form method="GET" action="{{ route('admin.pesanan.create') }}" class="lookup-form" style="flex-wrap:wrap;margin-top:12px" data-claim-form>
                    <input type="hidden" name="wa" value="{{ $order->customer?->phone }}">
                    <input type="hidden" name="customer" value="{{ $order->customer_id }}">
                    <input type="hidden" name="garansi" value="{{ $order->id }}">
                    @foreach ($activeItems as $item)
                        <label class="shared-phone-confirm">
                            <input type="checkbox" name="item[]" value="{{ $item->id }}">
                            {{ $item->label }} · klaim ke-{{ WarrantyBoard::nextClaimNumber($item) }}
                        </label>
                    @endforeach
                    <button type="submit" class="customer-btn primary">Buat Klaim Garansi</button>
                </form>
            @endif
        @endif
    </section>
@endif
