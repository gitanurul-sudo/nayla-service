{{-- Penawaran & keputusan pelanggan (Slice 3B; keputusan 1a–5a). --}}
@php
    use App\Modules\Diagnosis\Enums\DiagnosisStatus;
    use App\Modules\Diagnosis\Enums\QuoteStatus;
    use App\Modules\Orders\Enums\ServiceStatus;

    $tz = config('orders.number_timezone');
    $fmt = fn ($date) => $date->copy()->setTimezone($tz)->locale('id')->translatedFormat('j M Y, H:i');
    $approvedDiagnosis = $diagnosis?->status === DiagnosisStatus::Disetujui;
    $accepted = $quotes->firstWhere('status', QuoteStatus::Disetujui);
    $canSend = $approvedDiagnosis && (in_array($order->service_status, [ServiceStatus::DalamPemeriksaan, ServiceStatus::MenungguPersetujuan], true)
        || ($order->service_status === ServiceStatus::DalamPerbaikan && $accepted !== null));
    $pending = $quotes->firstWhere('status', QuoteStatus::Terkirim);
    $base = $pending ?? $quotes->first();
    $latest = $versions->first();
@endphp

@if ($approvedDiagnosis || $quotes->isNotEmpty())
    <section class="customers-card customer-form-card" id="penawaran">
        <p class="field-label">PENAWARAN KE PELANGGAN</p>

        @if ($pending && $order->service_status === ServiceStatus::MenungguPersetujuan)
            <div class="customer-alert" role="note">
                Versi {{ $pending->version_number }} · <strong>{{ $pending->formattedTotal() }}</strong> · {{ $pending->duration }} — menunggu jawaban pelanggan.
            </div>
            <p class="field-label" style="margin-top:12px">CATAT KEPUTUSAN PELANGGAN (versi {{ $pending->version_number }})</p>
            <form method="POST" action="{{ route('admin.penawaran.keputusan', [$order, $pending]) }}" style="display:inline">
                @csrf
                <input type="hidden" name="decision" value="setuju">
                <button type="submit" class="customer-btn primary"
                        onclick="return confirm('Catat pelanggan SETUJU {{ $pending->formattedTotal() }}? Status pesanan menjadi Dalam Perbaikan.')">
                    <i data-lucide="check"></i><span>Pelanggan Setuju</span>
                </button>
            </form>
            <form method="POST" action="{{ route('admin.penawaran.keputusan', [$order, $pending]) }}" class="lookup-form" style="margin-top:12px">
                @csrf
                <input type="hidden" name="decision" value="tolak">
                <div class="form-field" style="flex:1">
                    <label for="reject_note">Alasan pelanggan menolak</label>
                    <input type="text" id="reject_note" name="note" maxlength="500" required placeholder="Contoh: harga terlalu mahal">
                </div>
                <button type="submit" class="customer-btn"
                        onclick="return confirm('{{ $accepted ? 'Catat pelanggan MENOLAK tambahan? Perbaikan lanjut sesuai penawaran versi '.$accepted->version_number.'.' : 'Catat pelanggan MENOLAK? Pesanan dibatalkan tanpa biaya cek.' }}')">Pelanggan Tolak</button>
            </form>
        @endif

        @if ($canSend)
            <p class="field-label" style="margin-top:16px">{{ $accepted ? 'KIRIM PENAWARAN REVISI (kerusakan tambahan)' : ($pending ? 'KIRIM VERSI BARU (harga/durasi berubah)' : 'KIRIM PENAWARAN') }}</p>
            <form method="POST" action="{{ route('admin.penawaran.kirim', $order) }}" target="_blank" class="lookup-form" style="flex-wrap:wrap"
                  onsubmit="setTimeout(() => window.location.reload(), 800)">
                @csrf
                <input type="hidden" name="submission_token" value="{{ $quoteToken }}">
                <div class="form-field">
                    <label for="quote_total">Total biaya (Rp)</label>
                    <input type="text" inputmode="numeric" id="quote_total" name="total" required maxlength="15"
                           value="{{ old('total', $base?->total ?? $latest?->estimated_total) }}">
                </div>
                <div class="form-field">
                    <label for="quote_duration">Estimasi durasi</label>
                    <input type="text" id="quote_duration" name="duration" required maxlength="100"
                           value="{{ old('duration', $base?->duration ?? $latest?->estimated_duration) }}">
                </div>
                <div class="form-field" style="flex:1;min-width:220px">
                    <label for="quote_note">{{ $accepted ? 'Kerusakan tambahan (wajib, dikirim ke pelanggan)' : 'Catatan untuk pelanggan (opsional)' }}</label>
                    <input type="text" id="quote_note" name="note" maxlength="500" value="{{ old('note', $extraDamageNote ?? '') }}" @required($accepted)>
                </div>
                <button type="submit" class="customer-btn primary"><i data-lucide="send"></i><span>Kirim via WhatsApp</span></button>
            </form>
            <p class="form-hint">Diambil dari diagnosis versi terakhir; boleh diubah. Setelah dikirim, status pesanan menjadi Menunggu Persetujuan. Versi lama tetap tersimpan.</p>
        @endif

        @if ($quotes->isNotEmpty())
            <table class="history-table" style="margin-top:16px">
                <thead><tr><th>Versi</th><th>Total</th><th>Durasi</th><th>Dikirim</th><th>Status</th><th>Keputusan</th></tr></thead>
                <tbody>
                    @foreach ($quotes as $quote)
                        <tr>
                            <td>{{ $quote->version_number }}</td>
                            <td>{{ $quote->formattedTotal() }}</td>
                            <td>{{ $quote->duration }}</td>
                            <td>{{ $fmt($quote->sent_at) }} WIB · {{ $quote->sender->name }}</td>
                            <td data-quote-status="{{ $quote->version_number }}">{{ $quote->status->label() }}</td>
                            <td>
                                @if ($quote->decision)
                                    {{ $quote->decision->decision === 'setuju' ? 'Setuju' : 'Tolak' }}{{ $quote->decision->note ? ': '.$quote->decision->note : '' }}
                                    <small>({{ $quote->decision->recorder->name }}, {{ $fmt($quote->decision->created_at) }} WIB)</small>
                                @else
                                    —
                                @endif
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        @endif
    </section>
@endif
