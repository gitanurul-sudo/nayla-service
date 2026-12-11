{{-- Ringkasan bayar publik (Slice 6, 5a): hanya angka ringkas, tanpa metode/petugas/catatan. --}}
@if ($paymentSummary && ($paymentSummary['net'] > 0 || $paymentSummary['total'] !== null))
    <section class="track-card">
        <p class="track-label">Pembayaran</p>
        <p class="track-big" data-public-payment-status>{{ $paymentSummary['status']->label() }}</p>
        <dl class="track-rows">
            <div><dt>Sudah dibayar</dt><dd>Rp {{ number_format($paymentSummary['net'], 0, ',', '.') }}</dd></div>
            @if ($paymentSummary['remaining'] !== null && $paymentSummary['remaining'] > 0)
                <div class="is-due"><dt>Sisa (bayar saat ambil)</dt><dd data-public-remaining>Rp {{ number_format($paymentSummary['remaining'], 0, ',', '.') }}</dd></div>
            @endif
        </dl>
    </section>
@endif
