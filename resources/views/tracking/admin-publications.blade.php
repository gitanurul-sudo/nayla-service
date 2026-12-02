{{-- Panel "Update untuk Pelanggan" (Slice 4, keputusan 2a). $publications dari TrackingServiceProvider. --}}
@php($tz = config('orders.number_timezone'))
@php($last = $publications->first())

<section class="customers-card customer-form-card" id="update-pelanggan">
    <p class="field-label">UPDATE UNTUK PELANGGAN (CEK STATUS)</p>
    <p class="customers-description">
        Pelanggan hanya melihat update yang dipublikasikan di sini, bukan status internal.
        Status saat ini: <strong>{{ $order->service_status->label() }}</strong>
        @if ($last)
            · terakhir dipublikasikan: <strong>{{ $last->service_status->label() }}</strong>
        @else
            · <strong>belum pernah dipublikasikan</strong>
        @endif
    </p>

    <form method="POST" action="{{ route('admin.pesanan.publikasi', $order) }}" class="lookup-form" style="margin-top:12px;flex-wrap:wrap">
        @csrf
        <div class="form-field" style="flex:1;min-width:260px">
            <label for="public_note">Catatan untuk pelanggan (opsional, terlihat publik)</label>
            <input type="text" id="public_note" name="public_note" maxlength="500" value="{{ old('public_note') }}"
                   placeholder="Contoh: LCD sedang dipesan, estimasi besok siang">
            @error('public_note') <p class="field-error">{{ $message }}</p> @enderror
        </div>
        <button type="submit" class="customer-btn primary"><i data-lucide="megaphone"></i><span>Publikasikan</span></button>
    </form>
    <p class="form-hint">Jangan tulis PIN/pola, nomor HP, atau data pribadi di catatan.</p>

    @if ($publications->isNotEmpty())
        <table class="history-table" style="margin-top:12px">
            <thead><tr><th>Waktu</th><th>Status</th><th>Catatan publik</th><th>Oleh</th></tr></thead>
            <tbody>
                @foreach ($publications as $publication)
                    <tr>
                        <td>{{ $publication->created_at->copy()->setTimezone($tz)->locale('id')->translatedFormat('j M Y, H:i') }}</td>
                        <td>{{ $publication->service_status->label() }}</td>
                        <td>{{ $publication->public_note ?? '—' }}</td>
                        <td>{{ $publication->publisher->name }}</td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    @endif
</section>
