{{-- Ringkasan bayar publik (Slice 6, 5a): hanya angka ringkas, tanpa metode/petugas/catatan. --}}
@if ($paymentSummary && ($paymentSummary['net'] > 0 || $paymentSummary['total'] !== null))
    <section class="detail-card">
        <p class="eyebrow">PEMBAYARAN</p>
        <div class="total-box">
            <strong data-public-payment-status>{{ $paymentSummary['status']->label() }}</strong>
            <span>
                Sudah dibayar Rp {{ number_format($paymentSummary['net'], 0, ',', '.') }}
                @if ($paymentSummary['remaining'] !== null && $paymentSummary['remaining'] > 0)
                    · sisa <span data-public-remaining>Rp {{ number_format($paymentSummary['remaining'], 0, ',', '.') }}</span>
                @endif
            </span>
        </div>
    </section>
@endif
