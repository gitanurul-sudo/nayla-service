{{-- Ringkasan riwayat profil, hanya cabang login (RP-1, RP-2; spec §2.5). $s = array ringkasan. --}}
<p class="candidate-summary">
    {{ $s['total'] }} pesanan
    (Berjalan {{ $s['running'] }} · Selesai {{ $s['done'] }} · Batal {{ $s['cancelled'] }})
    · Pesanan terakhir
    {{ $s['last_at'] ? $s['last_at']->copy()->setTimezone(config('orders.number_timezone'))->locale('id')->translatedFormat('j M Y') : '—' }}
</p>
