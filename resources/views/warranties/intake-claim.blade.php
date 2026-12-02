{{-- Item klaim garansi di form penerimaan (Slice 7B; keputusan 4a). Data dari WarrantiesServiceProvider. --}}
@php
    $needsException = $claimItems->contains(fn ($item) => \App\Modules\Warranties\Queries\WarrantyBoard::nextClaimNumber($item) > 1);
@endphp
<div class="shared-phone-warning" data-intake-claim>
    <p class="form-section-title">KLAIM GARANSI · NOTA ASAL {{ $warrantyOf->order_number }}@if ((int) $warrantyOf->branch_id !== (int) auth()->user()->branch_id) <span data-cross-branch-source>(cabang {{ $warrantyOf->branch?->code }} · biaya sparepart ditanggung cabang ini)</span>@endif</p>
    @error('warranty_of_order_id') <p class="field-error">{{ $message }}</p> @enderror
    @error('warranty_claim.items') <p class="field-error">{{ $message }}</p> @enderror
    @if ($claimItems->isEmpty())
        <p class="field-error">Nota asal tidak punya garansi.</p>
    @endif
    @foreach ($claimItems as $item)
        @php($number = \App\Modules\Warranties\Queries\WarrantyBoard::nextClaimNumber($item))
        <label class="shared-phone-confirm">
            <input type="checkbox" name="warranty_claim[items][]" value="{{ $item->id }}"
                   @checked(in_array($item->id, $selectedItems, true)) @disabled(! $item->isActive())>
            {{ $item->label }} — {{ $item->days }} hari, s/d {{ $item->ends_on->locale('id')->translatedFormat('j M Y') }}
            · <strong>{{ $item->isActive() ? 'Klaim ke-'.$number : 'Garansi habis' }}</strong>
        </label>
    @endforeach
    @if ($needsException)
        <div class="form-field" style="margin-top:8px">
            <label for="exception_reason">Alasan pengecualian (wajib untuk klaim ke-2 dst.)</label>
            <input type="text" id="exception_reason" name="warranty_claim[exception_reason]" maxlength="500"
                   value="{{ old('warranty_claim.exception_reason') }}" placeholder="Contoh: kualitas barang dari toko, bukan kesalahan pemakai">
            @error('warranty_claim.exception_reason') <p class="field-error">{{ $message }}</p> @enderror
        </div>
    @endif
</div>
