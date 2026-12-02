{{-- Pembayaran & serah terima (Slice 6; keputusan 1a–5a). Data dari PaymentsServiceProvider. --}}
@php
    use App\Modules\Orders\Enums\ServiceStatus;
    use App\Modules\Payments\Enums\PaymentStatus;
    use App\Modules\Payments\Models\Payment;

    $rp = fn (?int $amount) => $amount === null ? '—' : Payment::rupiah($amount);
    $tzP = config('orders.number_timezone');
    $fmtP = fn ($date) => $date->copy()->setTimezone($tzP)->locale('id')->translatedFormat('j M Y, H:i');
    $status = $order->service_status;
    $canPay = $status !== ServiceStatus::Selesai && ($billing['remaining'] === null || $billing['remaining'] > 0);
    $canRefund = $billing['net'] > 0;
    $canHandOver = $handover === null && in_array($status, [ServiceStatus::SiapDiambil, ServiceStatus::Dibatalkan], true);
    $lunas = $billing['status'] === PaymentStatus::Lunas;
@endphp

<section class="customers-card customer-form-card" id="pembayaran">
    <p class="field-label">PEMBAYARAN & SERAH TERIMA</p>

    @if ($errors->hasAny(['amount', 'method', 'paid_at', 'note', 'receiver_name', 'handed_at', 'cancellation_fee']))
        <div class="customer-alert" role="alert">{{ $errors->first('amount') ?: $errors->first('method') ?: $errors->first('paid_at') ?: $errors->first('note') ?: $errors->first('receiver_name') ?: $errors->first('handed_at') ?: $errors->first('cancellation_fee') }}</div>
    @endif

    <dl class="customer-detail">
        <div><dt>Total tagihan</dt><dd data-billing-total>{{ $billing['total'] === null ? 'Belum ada (penawaran belum disetujui)' : $rp($billing['total']) }}</dd></div>
        <div><dt>Dibayar bersih</dt><dd data-billing-net>{{ $rp($billing['net']) }}@if ($billing['refunded'] > 0) <small>(bayar {{ $rp($billing['paid']) }} − refund {{ $rp($billing['refunded']) }})</small>@endif</dd></div>
        <div><dt>Sisa</dt><dd data-billing-remaining>{{ $rp($billing['remaining']) }}</dd></div>
        <div><dt>Status bayar</dt><dd><strong data-billing-status>{{ $billing['status']->label() }}</strong></dd></div>
    </dl>

    @if ($billing['refundDue'] > 0)
        <div class="customer-alert" role="alert" data-refund-due>
            <strong>{{ $rp($billing['refundDue']) }} harus dikembalikan ke pelanggan.</strong>
            {{ $status === ServiceStatus::Dibatalkan ? 'Pesanan batal; pembayaran melebihi biaya yang ditagih.' : 'Pembayaran melebihi total tagihan.' }}
            Catat refund setelah uang dikembalikan.
        </div>
    @endif

    @if ($status === ServiceStatus::Dibatalkan && $handover === null)
        <div class="customer-alert" role="alert" data-device-not-returned>HP belum dikembalikan ke pelanggan. Catat pengembalian saat diserahkan.</div>
    @endif

    @if ($payments->isNotEmpty())
        <table class="history-table" style="margin-top:12px">
            <thead><tr><th>Waktu diterima</th><th>Jenis</th><th>Metode</th><th>Nominal</th><th>Catatan</th><th>Dicatat</th></tr></thead>
            <tbody>
                @foreach ($payments as $payment)
                    <tr>
                        <td>{{ $fmtP($payment->paid_at) }}</td>
                        <td>{{ $payment->type->label() }}</td>
                        <td>{{ $payment->method->label() }}</td>
                        <td>{{ $payment->type->value === 'refund' ? '−' : '' }}{{ $rp($payment->amount) }}</td>
                        <td>{{ $payment->note ?? '—' }}</td>
                        <td>{{ $payment->recorder->name }}</td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    @endif

    @if ($canPay)
        <p class="field-label" style="margin-top:16px">{{ $billing['total'] === null ? 'CATAT DP' : 'CATAT PEMBAYARAN' }}</p>
        <form method="POST" action="{{ route('admin.pesanan.pembayaran', $order) }}" class="lookup-form" style="flex-wrap:wrap" data-payment-form>
            @csrf
            <input type="hidden" name="submission_token" value="{{ $paymentToken }}">
            <div class="form-field">
                <label for="pay_amount">Nominal (Rp)</label>
                <input type="text" inputmode="numeric" id="pay_amount" name="amount" maxlength="15" required value="{{ $billing['remaining'] ?? '' }}">
            </div>
            <div class="form-field">
                <label for="pay_method">Metode</label>
                <select id="pay_method" name="method" required>
                    @foreach ($paymentMethods as $method)
                        <option value="{{ $method->value }}">{{ $method->label() }}</option>
                    @endforeach
                </select>
            </div>
            <div class="form-field">
                <label for="pay_at">Diterima (WIB)</label>
                <input type="datetime-local" id="pay_at" name="paid_at" required max="{{ $nowLocal }}" value="{{ $nowLocal }}">
            </div>
            <div class="form-field" style="flex:1;min-width:180px">
                <label for="pay_note">Catatan</label>
                <input type="text" id="pay_note" name="note" maxlength="500">
            </div>
            <button type="submit" class="customer-btn primary">Simpan</button>
        </form>
    @endif

    @if ($canRefund)
        <details style="margin-top:12px">
            <summary class="field-label" style="cursor:pointer">CATAT REFUND</summary>
            <form method="POST" action="{{ route('admin.pesanan.refund', $order) }}" class="lookup-form" style="flex-wrap:wrap;margin-top:8px"
                  onsubmit="return confirm('Catat refund? Pembayaran bersih berkurang.')">
                @csrf
                <input type="hidden" name="submission_token" value="{{ $refundToken }}">
                <div class="form-field">
                    <label for="refund_amount">Nominal (Rp)</label>
                    <input type="text" inputmode="numeric" id="refund_amount" name="amount" maxlength="15" required value="{{ $billing['refundDue'] ?: '' }}">
                </div>
                <div class="form-field">
                    <label for="refund_method">Metode</label>
                    <select id="refund_method" name="method" required>
                        @foreach ($paymentMethods as $method)
                            <option value="{{ $method->value }}">{{ $method->label() }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="form-field">
                    <label for="refund_at">Dikembalikan (WIB)</label>
                    <input type="datetime-local" id="refund_at" name="paid_at" required max="{{ $nowLocal }}" value="{{ $nowLocal }}">
                </div>
                <div class="form-field" style="flex:1;min-width:180px">
                    <label for="refund_note">Alasan <span aria-hidden="true">*</span></label>
                    <input type="text" id="refund_note" name="note" maxlength="500" required placeholder="Contoh: DP dikembalikan, pesanan batal">
                </div>
                <button type="submit" class="customer-btn">Simpan Refund</button>
            </form>
        </details>
    @endif

    @if ($handover)
        <p class="field-label" style="margin-top:16px">SERAH TERIMA</p>
        <p class="customers-description" data-handover>
            {{ $handover->label() }} — {{ $handover->receiver_name }}, {{ $fmtP($handover->handed_at) }} WIB (dicatat {{ $handover->handler->name }})
            @if ($handover->condition_note)<br>Kondisi/kelengkapan: {{ $handover->condition_note }}@endif
        </p>
    @elseif ($canHandOver)
        <p class="field-label" style="margin-top:16px">{{ $status === ServiceStatus::Dibatalkan ? 'CATAT PENGEMBALIAN HP' : 'SERAH TERIMA HP' }}</p>
        @if ($status === ServiceStatus::SiapDiambil && ! $lunas)
            <p class="customers-description" data-handover-blocked>Belum lunas. Catat pembayaran sisa {{ $rp($billing['remaining']) }} dulu sebelum HP diserahkan.</p>
        @else
            <form method="POST" action="{{ route('admin.pesanan.serah-terima', $order) }}" class="lookup-form" style="flex-wrap:wrap"
                  onsubmit="return confirm('{{ $status === ServiceStatus::SiapDiambil ? 'Catat serah terima? Pesanan menjadi Selesai dan PIN/pola dihapus.' : 'Catat HP sudah dikembalikan ke pelanggan?' }}')">
                @csrf
                <div class="form-field">
                    <label for="receiver_name">Nama penerima</label>
                    <input type="text" id="receiver_name" name="receiver_name" maxlength="100" required value="{{ old('receiver_name', $order->customer?->name) }}">
                </div>
                <div class="form-field">
                    <label for="handed_at">Waktu (WIB)</label>
                    <input type="datetime-local" id="handed_at" name="handed_at" required max="{{ $nowLocal }}" value="{{ $nowLocal }}">
                </div>
                <div class="form-field" style="flex:1;min-width:220px">
                    <label for="condition_note">Kondisi / kelengkapan</label>
                    <input type="text" id="condition_note" name="condition_note" maxlength="1000" placeholder="Contoh: HP + charger, layar mulus, dites menyala">
                </div>
                @if ($status === ServiceStatus::SiapDiambil)
                    @include('warranties.handover-fields', ['order' => $order])
                @endif
                <button type="submit" class="customer-btn primary">Simpan Serah Terima</button>
            </form>
        @endif
    @endif
</section>
